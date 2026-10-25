<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Forms;

use SilverShop\Cart\ShoppingCart;
use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Order;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;

/**
 * Blocks the checkout shipping-method step's "Continue" when the chosen method is a
 * {@link DeliveryZoneShippingMethod} whose per-zone minimum the cart subtotal does not meet — surfacing the
 * "add X more" message on the field instead of letting the order advance. Any other submission passes: a
 * delivery method with no minimum, an addressless pickup method, or no method at all — so pickup is never
 * blocked by this gate.
 *
 * It is a *validator*, not an {@link \SilverShop\Model\Modifiers\OrderModifier}: it never alters the order
 * total, it only decides whether the step may advance.
 */
class DeliveryMinimumValidator extends RequiredFieldsValidator
{
    protected ?Order $order = null;

    /**
     * Supply the order to gate against. When unset, the current shopping cart is used at validation time.
     */
    public function setOrder(?Order $order): static
    {
        $this->order = $order;

        return $this;
    }

    public function php($data): bool
    {
        // Honour any required-field behaviour, but only when a form is attached (it always is in production;
        // in isolation there is nothing to require anyway).
        $valid = isset($this->form) ? (bool) parent::php($data) : true;

        if (empty($data['ShippingMethodID'])) {
            return $valid;
        }

        $method = DeliveryZoneShippingMethod::get()->byID((int) $data['ShippingMethodID']);
        if ($method === null || !$method->hasMinimumOrder()) {
            return $valid;
        }

        $order = $this->order ?? ShoppingCart::curr();
        if ($order === null || !$order->exists()) {
            return $valid;
        }

        $subtotal = (float) $order->SubTotal();
        if (!$method->meetsMinimumOrder($subtotal)) {
            $this->validationError('ShippingMethodID', $method->getMinimumOrderMessage($subtotal), 'bad');
            $valid = false;
        }

        return $valid;
    }
}
