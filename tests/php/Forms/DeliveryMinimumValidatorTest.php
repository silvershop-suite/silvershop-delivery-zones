<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Forms;

use SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator;
use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Order;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverStripe\Dev\SapphireTest;

/**
 * The checkout gate: Continue is blocked only when the chosen method is a DeliveryZoneShippingMethod whose
 * minimum the cart subtotal misses. Every other submission passes, so pickup / flat-rate stay available.
 */
class DeliveryMinimumValidatorTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testBlocksBelowMinimum(): void
    {
        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'Enabled' => 1, 'MinOrderAmount' => 25]);
        $method->write();

        $validator = DeliveryMinimumValidator::create()->setOrder($this->emptyOrder());

        $this->assertFalse($validator->php(['ShippingMethodID' => $method->ID]));

        $errors = $validator->getErrors() ?? [];
        $this->assertContains('ShippingMethodID', array_column($errors, 'fieldName'));
    }

    public function testPassesWhenNoMinimum(): void
    {
        $method = DeliveryZoneShippingMethod::create(['Name' => 'Local', 'Enabled' => 1, 'MinOrderAmount' => 0]);
        $method->write();

        $validator = DeliveryMinimumValidator::create()->setOrder($this->emptyOrder());

        $this->assertTrue($validator->php(['ShippingMethodID' => $method->ID]));
    }

    public function testPassesForNonDeliveryMethod(): void
    {
        $other = ShippingMethod::create(['Name' => 'Flat', 'Enabled' => 1]);
        $other->write();

        $validator = DeliveryMinimumValidator::create()->setOrder($this->emptyOrder());

        // A non-delivery-zone method id is ignored by the gate.
        $this->assertTrue($validator->php(['ShippingMethodID' => $other->ID]));
    }

    public function testPassesWithNoSelection(): void
    {
        $validator = DeliveryMinimumValidator::create()->setOrder($this->emptyOrder());

        $this->assertTrue($validator->php([]));
    }

    private function emptyOrder(): Order
    {
        $order = Order::create();
        $order->write();

        return $order; // no items → SubTotal 0
    }
}
