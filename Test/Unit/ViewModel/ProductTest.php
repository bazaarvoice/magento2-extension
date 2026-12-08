<?php
/**
 * Copyright © Bazaarvoice, Inc. All rights reserved.
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Bazaarvoice\Connector\Test\Unit\ViewModel;

use Bazaarvoice\Connector\Api\ConfigProviderInterface;
use Bazaarvoice\Connector\Logger\Logger;
use Bazaarvoice\Connector\Model\CurrentProductProvider;
use Bazaarvoice\Connector\Model\Dcc;
use Bazaarvoice\Connector\Model\StringFormatter;
use Bazaarvoice\Connector\ViewModel\Product;
use Magento\Catalog\Model\Product as CatalogProduct;
use Magento\Catalog\Model\ProductRepository;
use Magento\ConfigurableProduct\Helper\Data;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\Registry;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use PHPUnit\Framework\TestCase;

class ProductTest extends TestCase
{
    public function testGetChildrenJsonWithNoChildren(): void
    {
        $this->assertChildrenJson([], [], '[]');
    }

    public function testGetChildrenJsonWithChild(): void
    {
        $child = $this->createPartialMock(CatalogProduct::class, ['getSku']);
        $child->expects($this->once())->method('getSku')->willReturn('child.blue');
        $child->setData('color', '17');

        $this->assertChildrenJson([$child], ['93_17_' => 'child_bv46_blue'], '{"93_17_":"child_bv46_blue"}');
    }

    private function assertChildrenJson(array $children, array $expectedMap, string $expectedJson): void
    {
        $config = $this->createStub(ConfigProviderInterface::class);
        $config->method('isRrChildrenEnabled')->willReturn(true);
        $state = $this->createStub(State::class);
        $state->method('getAreaCode')->willReturn('frontend');
        $handler = new TestHandler();
        $logger = new Logger('bazaarvoice', $config, $state, [$handler]);
        $type = $this->createStub(Configurable::class);
        $type->method('getUsedProductCollection')->willReturn($children);
        $type->method('getConfigurableAttributes')->willReturn([
            new DataObject(['product_attribute' => new DataObject(['id' => 93, 'attribute_code' => 'color'])])
        ]);
        $product = $this->createStub(CatalogProduct::class);
        $product->method('getId')->willReturn(1);
        $product->method('getTypeId')->willReturn(Configurable::TYPE_CODE);
        $product->method('getTypeInstance')->willReturn($type);
        $provider = $this->createStub(CurrentProductProvider::class);
        $provider->method('getProduct')->willReturn($product);
        $viewModel = new Product(
            $this->createStub(Registry::class),
            $config,
            new StringFormatter($config),
            $logger,
            $this->createStub(Data::class),
            $this->createStub(ProductRepository::class),
            $this->createStub(Escaper::class),
            $this->createStub(Dcc::class),
            $provider
        );

        $this->expectOutputString("Configurable product children\n");
        $this->assertSame($expectedJson, $viewModel->getChildrenJson());
        $records = $handler->getRecords();
        $this->assertCount(1, $records);
        $this->assertSame(Level::Info, $records[0]->level);
        $this->assertSame('Configurable product children', $records[0]->message);
        $this->assertSame(['children' => $expectedMap], $records[0]->context);
    }
}
