<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Extension\Stub;

use SilverShop\Model\Address;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Dev\TestOnly;

/**
 * A carrier that goes everywhere for one price. Like silvershop/shipping's table method with such a price, it doesn't
 * require an address.
 */
class ShippingMethodStub extends ShippingMethod implements TestOnly
{
    private static string $table_name = 'SilverShop_DeliveryZones_ShippingMethodStub';

    public function calculateRate(ShippingPackage $package, Address $address): float|int|null
    {
        return $this->CalculatedRate = 5;
    }
}
