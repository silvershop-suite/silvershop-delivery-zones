<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Model;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Address;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\Model\ZoneRegion;
use SilverShop\Shipping\Model\ZonedShippingRate;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Dev\SapphireTest;

/**
 * The DeliveryZoneShippingMethod contract: the inherited zone engine supplies the availability gate +
 * per-zone fee, and the subclass adds the per-method minimum-order helpers.
 */
class DeliveryZoneShippingMethodTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testMinimumOrderHelpersWithNoMinimum(): void
    {
        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'MinOrderAmount' => 0]);

        $this->assertFalse($method->hasMinimumOrder());
        $this->assertTrue($method->meetsMinimumOrder(0));
        $this->assertTrue($method->meetsMinimumOrder(5));
        $this->assertSame(0.0, $method->getMinimumOrderShortfall(0));
        $this->assertSame('', $method->getMinimumOrderMessage(0));
    }

    public function testMinimumOrderHelpersWithMinimum(): void
    {
        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'MinOrderAmount' => 25]);

        $this->assertTrue($method->hasMinimumOrder());
        $this->assertFalse($method->meetsMinimumOrder(10));
        $this->assertTrue($method->meetsMinimumOrder(25));
        $this->assertTrue($method->meetsMinimumOrder(30));

        $this->assertSame(15.0, $method->getMinimumOrderShortfall(10));
        $this->assertSame(0.0, $method->getMinimumOrderShortfall(25));
        $this->assertSame(0.0, $method->getMinimumOrderShortfall(40));

        $this->assertNotSame('', $method->getMinimumOrderMessage(10));
        $this->assertSame('', $method->getMinimumOrderMessage(25));
    }

    public function testCalculateRateReturnsZoneFeeInArea(): void
    {
        $method = $this->makeMethodWithZone(5.0, 25.0);

        $package = ShippingPackage::create(0, [0, 0, 0], ['value' => 10, 'quantity' => 1]);
        $inArea = Address::create(['Country' => 'NZ']);

        $this->assertEqualsWithDelta(5.0, (float) $method->calculateRate($package, $inArea), 0.001);
    }

    public function testCalculateRateReturnsNullOutOfArea(): void
    {
        $method = $this->makeMethodWithZone(5.0, 25.0);

        $package = ShippingPackage::create(0, [0, 0, 0], ['value' => 10, 'quantity' => 1]);
        $outOfArea = Address::create(['Country' => 'AU']);

        $this->assertNull(
            $method->calculateRate($package, $outOfArea),
            'A genuinely out-of-area address must yield a null rate (dropped by the estimator), not a fatal'
        );
    }

    /**
     * Create a DeliveryZoneShippingMethod with a single NZ delivery zone and a flat (unconstrained) rate.
     */
    private function makeMethodWithZone(float $rate, float $minOrder): DeliveryZoneShippingMethod
    {
        $zone = Zone::create(['Name' => 'Local']);
        $zone->write();

        $region = ZoneRegion::create(['Country' => 'NZ', 'ZoneID' => $zone->ID]);
        $region->write();

        $method = DeliveryZoneShippingMethod::create([
            'Name' => 'Local delivery',
            'Enabled' => 1,
            'MinOrderAmount' => $minOrder,
        ]);
        $method->write();

        $flatRate = ZonedShippingRate::create([
            'Rate' => $rate,
            'ZoneID' => $zone->ID,
            'ZonedShippingMethodID' => $method->ID,
        ]);
        $flatRate->write();

        return $method;
    }
}
