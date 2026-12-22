<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Model;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\DeliveryZones\Tests\ZoneFixture;
use SilverShop\Shipping\Model\ZoneRegion;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldDataColumns;

/**
 * Where the shop delivers, what it costs and the minimum order.
 */
class DeliveryZoneShippingMethodTest extends SapphireTest
{
    use ZoneFixture;

    protected $usesDatabase = true;

    public function testMinimumOrderHelpersWithNoMinimum(): void
    {
        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'MinOrderAmount' => 0]);

        $this->assertFalse($method->hasMinimumOrder());
        $this->assertTrue($method->meetsMinimumOrder(0));
        $this->assertSame(0.0, $method->getMinimumOrderShortfall(0));
        $this->assertSame('', $method->getMinimumOrderMessage(0));
    }

    public function testMinimumOrderHelpersWithMinimum(): void
    {
        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'MinOrderAmount' => 25]);

        $this->assertTrue($method->hasMinimumOrder());
        $this->assertFalse($method->meetsMinimumOrder(24.99));
        $this->assertTrue($method->meetsMinimumOrder(25));
        $this->assertSame(15.0, $method->getMinimumOrderShortfall(10));
        $this->assertSame(0.0, $method->getMinimumOrderShortfall(40));
        $this->assertStringContainsString('15', $method->getMinimumOrderMessage(10));
        $this->assertSame('', $method->getMinimumOrderMessage(25));
    }

    public function testRateOnlyInTheZone(): void
    {
        $method = $this->deliveryMethod('2130-2139, 2150');

        $this->assertSame(3.5, $method->calculateRate($this->package(), $this->address('2132JE')));
        $this->assertSame(3.5, $method->calculateRate($this->package(), $this->address('2150 AB')));
        $this->assertNull($method->calculateRate($this->package(), $this->address('9711 AB')));
        $this->assertNull($method->calculateRate($this->package(), $this->address('2132', 'BE')));
    }

    public function testAnotherMethodsZoneDoesNotCount(): void
    {
        $near = $this->deliveryMethod('2132');
        $far = $this->deliveryMethod('9711', 0, [['Rate' => 9]], 'Far');

        $this->assertNull($near->calculateRate($this->package(), $this->address('9711 AB')));
        $this->assertSame(9.0, $far->calculateRate($this->package(), $this->address('9711 AB')));
    }

    public function testFreeFromAnAmount(): void
    {
        $method = $this->deliveryMethod('2132', 0, [
            ['Rate' => 3.5],
            ['Rate' => 0, 'ValueMin' => 50, 'ValueMax' => 99999],
        ]);

        $this->assertSame(3.5, $method->calculateRate($this->package(49.99), $this->address('2132 JE')));
        $this->assertSame(0.0, $method->calculateRate($this->package(50), $this->address('2132 JE')));
    }

    public function testNoRateOutsideItsLimits(): void
    {
        $method = $this->deliveryMethod('2132', 0, [['Rate' => 3.5, 'QuantityMin' => 1, 'QuantityMax' => 10]]);

        $this->assertSame(3.5, $method->calculateRate($this->package(10, 10), $this->address('2132 JE')));
        $this->assertNull($method->calculateRate($this->package(10, 11), $this->address('2132 JE')));
    }

    public function testManyPostcodesFitInOneRegion(): void
    {
        $list = implode(', ', array_map(static fn (int $n): string => $n . '-' . ($n + 5), range(1000, 1190, 10)));
        $method = $this->deliveryMethod($list);

        $this->assertSame($list, ZoneRegion::get()->first()->PostalCode);
        $this->assertSame(3.5, $method->calculateRate($this->package(), $this->address('1195 AB')));
    }

    public function testCmsShowsTheZoneByName(): void
    {
        $method = $this->deliveryMethod('2132');
        $rates = $method->getCMSFields()->dataFieldByName('Rates');

        $this->assertInstanceOf(GridField::class, $rates);
        $columns = $rates->getConfig()->getComponentByType(GridFieldDataColumns::class);
        $this->assertArrayHasKey('Zone.Name', $columns->getDisplayFields($rates));
        $this->assertArrayNotHasKey('ZoneID', $columns->getDisplayFields($rates));

        $postcode = ZoneRegion::get()->first()->getCMSFields()->dataFieldByName('PostalCode');
        $this->assertStringContainsString('2130-2139', (string) $postcode->getDescription());
    }

    private function package(float $value = 10, int $quantity = 1): ShippingPackage
    {
        return ShippingPackage::create(0, [0, 0, 0], ['value' => $value, 'quantity' => $quantity]);
    }
}
