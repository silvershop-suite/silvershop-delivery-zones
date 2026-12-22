<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Address;
use SilverShop\Model\Order;
use SilverShop\Page\Product;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\Model\ZonedShippingRate;
use SilverShop\Shipping\Model\ZoneRegion;

/**
 * A shop that delivers itself, and an order for it.
 */
trait ZoneFixture
{
    /**
     * @param array<int, array<string, mixed>> $rates fields per rate; default one fee of 3.50
     */
    protected function deliveryMethod(
        string $postcodes,
        float $minimum = 0,
        array $rates = [['Rate' => 3.5]],
        string $name = 'Local delivery'
    ): DeliveryZoneShippingMethod {
        $zone = Zone::create(['Name' => $name]);
        $zone->write();
        ZoneRegion::create(['Country' => 'NL', 'PostalCode' => $postcodes, 'ZoneID' => $zone->ID])->write();
        $method = DeliveryZoneShippingMethod::create([
            'Name' => $name,
            'Enabled' => 1,
            'MinOrderAmount' => $minimum,
        ]);
        $method->write();
        foreach ($rates as $rate) {
            ZonedShippingRate::create($rate + ['ZoneID' => $zone->ID, 'ZonedShippingMethodID' => $method->ID])->write();
        }

        return $method;
    }

    protected function address(string $postcode, string $country = 'NL'): Address
    {
        return Address::create([
            'Country' => $country,
            'State' => 'Test State',
            'City' => 'Test City',
            'Address' => '1 Test Street',
            'PostalCode' => $postcode,
        ]);
    }

    /**
     * An order of one product at this price, to this postcode.
     */
    protected function orderOf(float $price, string $postcode = '2132 JE'): Order
    {
        $product = Product::create(['Title' => 'Pens', 'BasePrice' => $price]);
        $product->write();
        $product->publishSingle();
        $address = $this->address($postcode);
        $address->write();
        $order = Order::create();
        $order->ShippingAddressID = $address->ID;
        $order->write();
        $item = $product->createItem(1);
        $item->OrderID = $order->ID;
        $item->write();
        $order->calculate();
        $order->write();

        return $order;
    }
}
