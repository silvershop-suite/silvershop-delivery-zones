<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Extension;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Order;
use SilverShop\Shipping\Model\Zone;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DataList;

/**
 * Adds the delivery-zone availability + minimum-order helpers to an {@link Order}: whether the shipping
 * address falls in a delivery zone, and — for a selected {@link DeliveryZoneShippingMethod} — whether the
 * cart meets the per-zone minimum and by how much it falls short. These are the read-side helpers the
 * checkout gate and any storefront template consume; the actual block lives in
 * {@link \SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator}.
 *
 * The minimum is compared against {@link Order::SubTotal()} (the cart line subtotal, before shipping /
 * modifiers), matching how the shipping module's own ValueMin/ValueMax rate constraints are measured.
 *
 * @extends Extension<Order>
 */
class OrderDeliveryZoneExtension extends Extension
{
    private static array $casting = [
        'DeliveryMinShortfall' => 'Currency',
    ];

    /**
     * The delivery zones matching the order's shipping address (null when there is no address, or none match).
     */
    public function getDeliveryZones(): ?DataList
    {
        $address = $this->getOwner()->getShippingAddress();
        if ($address === null || !$address->exists()) {
            return null;
        }

        return Zone::get_zones_for_address($address);
    }

    /**
     * True when the order's shipping address falls inside at least one delivery zone.
     */
    public function HasDeliveryZoneMatch(): bool
    {
        $zones = $this->getDeliveryZones();

        return $zones !== null && $zones->exists();
    }

    /**
     * Comma-separated names of the matched delivery zones (for messaging); '' when none match.
     */
    public function DeliveryZoneNames(): string
    {
        $zones = $this->getDeliveryZones();
        if ($zones === null || !$zones->exists()) {
            return '';
        }

        return implode(', ', $zones->column('Name'));
    }

    /**
     * The order's selected shipping method when it is a {@link DeliveryZoneShippingMethod}, else null.
     */
    public function getSelectedDeliveryZoneMethod(): ?DeliveryZoneShippingMethod
    {
        $method = $this->getOwner()->ShippingMethod();
        if ($method instanceof DeliveryZoneShippingMethod && $method->exists()) {
            return $method;
        }

        return null;
    }

    /**
     * True unless the order has a selected delivery-zone method whose minimum the cart subtotal misses.
     * Always true when there is no delivery-zone method or it has no minimum — so pickup is never gated here.
     */
    public function DeliveryMeetsMinimum(): bool
    {
        $method = $this->getSelectedDeliveryZoneMethod();
        if ($method === null) {
            return true;
        }

        return $method->meetsMinimumOrder((float) $this->getOwner()->SubTotal());
    }

    /**
     * How much more the cart needs to meet the selected delivery-zone method's minimum (0 when met / n/a).
     */
    public function getDeliveryMinShortfall(): float
    {
        $method = $this->getSelectedDeliveryZoneMethod();
        if ($method === null) {
            return 0.0;
        }

        return $method->getMinimumOrderShortfall((float) $this->getOwner()->SubTotal());
    }

    /**
     * The localised under-minimum message for the selected delivery-zone method, or '' when met / n/a.
     */
    public function DeliveryMinOrderMessage(): string
    {
        $method = $this->getSelectedDeliveryZoneMethod();
        if ($method === null) {
            return '';
        }

        return $method->getMinimumOrderMessage((float) $this->getOwner()->SubTotal());
    }
}
