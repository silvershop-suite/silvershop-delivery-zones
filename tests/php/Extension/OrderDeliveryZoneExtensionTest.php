<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Extension;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Address;
use SilverShop\Model\Order;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\Model\ZoneRegion;
use SilverStripe\Dev\SapphireTest;

/**
 * The order-level delivery-zone helpers: availability detection from the shipping address, and the
 * minimum-order gate for a selected DeliveryZoneShippingMethod (compared against SubTotal).
 */
class OrderDeliveryZoneExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testHasDeliveryZoneMatchInArea(): void
    {
        $this->makeNzZone();
        $order = $this->orderWithAddress('NZ');

        $this->assertTrue($order->HasDeliveryZoneMatch());
        $this->assertStringContainsString('Local', $order->DeliveryZoneNames());
    }

    public function testHasDeliveryZoneMatchOutOfArea(): void
    {
        $this->makeNzZone();
        $order = $this->orderWithAddress('AU');

        $this->assertFalse($order->HasDeliveryZoneMatch());
        $this->assertSame('', $order->DeliveryZoneNames());
    }

    public function testNoAddressMeansNoMatch(): void
    {
        $this->makeNzZone();
        $order = Order::create();
        $order->write();

        $this->assertFalse($order->HasDeliveryZoneMatch());
    }

    public function testSelectedMethodMinimumGate(): void
    {
        $this->makeNzZone();
        $order = $this->orderWithAddress('NZ');

        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'Enabled' => 1, 'MinOrderAmount' => 25]);
        $method->write();
        $order->ShippingMethodID = $method->ID;
        $order->write();

        // No items → SubTotal 0 → below the 25 minimum.
        $selected = $order->getSelectedDeliveryZoneMethod();
        $this->assertNotNull($selected);
        $this->assertSame($method->ID, $selected->ID);
        $this->assertFalse($order->DeliveryMeetsMinimum());
        $this->assertSame(25.0, $order->getDeliveryMinShortfall());
        $this->assertNotSame('', $order->DeliveryMinOrderMessage());
    }

    public function testNoMinimumMethodAlwaysMeets(): void
    {
        $order = $this->orderWithAddress('NZ');

        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'Enabled' => 1, 'MinOrderAmount' => 0]);
        $method->write();
        $order->ShippingMethodID = $method->ID;
        $order->write();

        $this->assertTrue($order->DeliveryMeetsMinimum());
        $this->assertSame(0.0, $order->getDeliveryMinShortfall());
        $this->assertSame('', $order->DeliveryMinOrderMessage());
    }

    public function testNonDeliveryMethodIsNotGated(): void
    {
        $order = Order::create();
        $order->write();

        // No delivery-zone method selected → gate is a no-op (pickup / other methods are unaffected).
        $this->assertNull($order->getSelectedDeliveryZoneMethod());
        $this->assertTrue($order->DeliveryMeetsMinimum());
        $this->assertSame(0.0, $order->getDeliveryMinShortfall());
    }

    private function makeNzZone(): Zone
    {
        $zone = Zone::create(['Name' => 'Local']);
        $zone->write();

        $region = ZoneRegion::create(['Country' => 'NZ', 'ZoneID' => $zone->ID]);
        $region->write();

        return $zone;
    }

    private function orderWithAddress(string $country): Order
    {
        // Core Address requires Country/State/City/Address on write. State + City stay wildcard-matched by the
        // zone region, so only Country decides the in-area / out-of-area match used by these tests.
        $address = Address::create([
            'Country' => $country,
            'State' => 'Test State',
            'City' => 'Test City',
            'Address' => '1 Test Street',
        ]);
        $address->write();

        $order = Order::create();
        $order->ShippingAddressID = $address->ID;
        $order->write();

        return $order;
    }
}
