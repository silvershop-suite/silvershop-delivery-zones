<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Extension;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\DeliveryZones\Service\DeliveryZones;
use SilverShop\Model\Order;
use SilverShop\Shipping\Model\Zone;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\DataList;

/**
 * What a template or another module can ask an {@link Order} about delivery by the shop itself, and the last check of
 * the minimum order in a checkout form.
 *
 * The minimum is compared with {@link Order::SubTotal()}: the products, before discount and delivery costs.
 *
 * @extends Extension<Order>
 */
class OrderDeliveryZoneExtension extends Extension
{
    private static array $casting = [
        'DeliveryMinShortfall' => 'Currency',
    ];

    /**
     * Checks the minimum when an order is placed with core's checkout forms: for the shipping method sent with the
     * form (one page), or the order's own on the separate payment page. The step where the method is chosen has
     * {@see \SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator}; other steps aren't about delivery.
     */
    protected function onValidateDataOnCheckout(ValidationResult $result): void
    {
        $request = Controller::curr()?->getRequest();
        if (!$request) {
            return;
        }
        $field = '';
        $method = null;
        foreach ($request->postVars() as $name => $value) {
            if (is_string($name) && str_ends_with($name, 'ShippingMethodID') && is_numeric($value)) {
                $field = $name;
                $method = DeliveryZoneShippingMethod::get()->byID((int) $value);
            }
        }
        if ($field === '' && $request->param('Action') === 'PaymentForm') {
            $method = $this->getSelectedDeliveryZoneMethod();
        }
        $message = $method?->getMinimumOrderMessage((float) $this->getOwner()->SubTotal()) ?? '';
        if ($message !== '') {
            $result->addFieldError($field, $message);
        }
    }

    /**
     * The zones the shop delivers to that the order's delivery address is in; null when there is no address or none
     * matches.
     */
    public function getDeliveryZones(): ?DataList
    {
        $address = $this->getOwner()->getShippingAddress();
        if ($address === null || !$address->exists()) {
            return null;
        }
        $zones = DeliveryZones::singleton();
        $ids = $zones->matching($address, $zones->served());

        return $ids === [] ? null : Zone::get()->byIDs($ids);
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
