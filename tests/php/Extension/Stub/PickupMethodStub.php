<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Extension\Stub;

/**
 * Stands in for a shop's own pickup method, such as click-and-collect's.
 */
class PickupMethodStub extends ShippingMethodStub
{
    private static string $table_name = 'SilverShop_DeliveryZones_PickupMethodStub';
}
