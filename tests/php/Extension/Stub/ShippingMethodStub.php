<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Extension\Stub;

use SilverShop\Model\Address;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Dev\TestOnly;

/**
 * Pickup (no address needed), or a carrier that goes everywhere.
 */
class ShippingMethodStub extends ShippingMethod implements TestOnly
{
    private static array $db = [
        'IsCarrier' => 'Boolean',
    ];

    private static string $table_name = 'SilverShop_DeliveryZones_ShippingMethodStub';

    public function calculateRate(ShippingPackage $package, Address $address): float|int|null
    {
        return $this->CalculatedRate = 5;
    }

    public function requiresAddress(): bool
    {
        return (bool) $this->getField('IsCarrier');
    }
}
