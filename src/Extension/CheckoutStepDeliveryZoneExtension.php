<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Extension;

use SilverShop\Cart\ShoppingCart;
use SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator;
use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPageController;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\LiteralField;

/**
 * Wires the delivery-zone minimum-order gate + messaging into the stepped-checkout shipping-method step.
 *
 * The step ({@link \SilverShop\Shipping\Checkout\Step\CheckoutStepShippingMethod}) is itself an
 * {@link Extension} applied to {@link CheckoutPageController} and fires updateShippingMethodForm /
 * onSetShippingMethod on the controller — so this extension lives on the controller too, and hooks those
 * events with no core or theme edits. It does two things:
 *
 *  - attaches {@link DeliveryMinimumValidator} so "Continue" is blocked (with the "add X more" message) when
 *    the chosen delivery-zone method's minimum is not met;
 *  - injects an informational notice: "we don't deliver to your area" when a delivery method exists but no
 *    zone matched the address, or the under-minimum hint for an available-but-below-minimum delivery method.
 *
 * @extends Extension<CheckoutPageController>
 */
class CheckoutStepDeliveryZoneExtension extends Extension
{
    public function updateShippingMethodForm(Form $form): void
    {
        $order = ShoppingCart::curr();
        if ($order === null || !$order->exists()) {
            return;
        }

        // Gate: block Continue when the chosen delivery-zone method's minimum is not met.
        $form->setValidator(DeliveryMinimumValidator::create()->setOrder($order));

        $notice = $this->deliveryNotice($order);
        if ($notice !== '') {
            $form->Fields()->unshift(LiteralField::create('DeliveryZoneNotice', $notice));
        }
    }

    /**
     * Build the informational notice (out-of-area, or an under-minimum hint) for the current cart, or '' when
     * there is nothing to say. Returned as a safe HTML fragment: the out-of-area copy is escaped, and the
     * under-minimum message is built from shop-formatted amounts only.
     */
    private function deliveryNotice(Order $order): string
    {
        $enabledDeliveryMethods = DeliveryZoneShippingMethod::get()->filter('Enabled', 1);
        if (!$enabledDeliveryMethods->exists()) {
            return '';
        }

        $address = $order->getShippingAddress();
        $hasAddress = $address !== null && $address->exists();

        // Which delivery-zone methods are actually available for this address (zone matched + rate returned)?
        $available = [];
        foreach ($order->getShippingEstimates() as $estimate) {
            if ($estimate instanceof DeliveryZoneShippingMethod) {
                $available[] = $estimate;
            }
        }

        // Out-of-area: we offer delivery somewhere, an address is set, but nothing matched here.
        if ($hasAddress && $available === []) {
            return '<p class="message warning">'
                . Convert::raw2xml(_t(
                    self::class . '.OutOfArea',
                    "Sorry, we don't currently deliver to your area."
                ))
                . '</p>';
        }

        // Under-minimum hint for an available delivery method the cart does not yet qualify for.
        $subtotal = (float) $order->SubTotal();
        foreach ($available as $method) {
            $message = $method->getMinimumOrderMessage($subtotal);
            if ($message !== '') {
                return '<p class="message warning">' . Convert::raw2xml($message) . '</p>';
            }
        }

        return '';
    }
}
