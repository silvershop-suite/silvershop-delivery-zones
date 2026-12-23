<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Extension;

use SilverShop\Cart\ShoppingCart;
use SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator;
use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\DeliveryZones\Service\DeliveryZones;
use SilverShop\Model\Address;
use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPageController;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\Validation\CompositeValidator;
use SilverStripe\Model\ArrayData;

/**
 * Delivery by the shop itself in the checkout:
 *
 * - the step where the shipping method is chosen says so when nothing can be delivered to the address, or how much to
 *   add for delivery, and doesn't continue with a delivery method below its minimum;
 * - a later step goes back to that one when the cart dropped below the minimum afterwards;
 * - the cards of silvershop-suite/storefront-components say how much to add (stepped and one page), and its one-page
 *   form says so when nothing can be delivered to the address.
 *
 * The one-page form itself is checked in {@see OrderDeliveryZoneExtension}.
 *
 * @extends Extension<CheckoutPageController>
 */
class CheckoutStepDeliveryZoneExtension extends Extension
{
    private const STEP = 'shippingmethod';

    protected function updateShippingMethodForm(Form $form): void
    {
        $order = ShoppingCart::curr();
        if ($order === null || !$order->exists()) {
            return;
        }

        // Next to a validator another module may have set, not instead of it.
        $minimum = DeliveryMinimumValidator::create()->setOrder($order);
        $existing = $form->getValidator();
        $form->setValidator($existing ? CompositeValidator::create([$existing, $minimum]) : $minimum);

        $notice = $this->notice($order);
        if ($notice !== '') {
            $form->Fields()->unshift(LiteralField::create(
                'DeliveryZoneNotice',
                '<p class="message warning">' . Convert::raw2xml($notice) . '</p>'
            ));
        }
    }

    /**
     * Back to the delivery step with a method the cart no longer qualifies for, unless an earlier step isn't finished.
     *
     * @param array<string, mixed> $steps
     */
    protected function updateFirstIncompleteCheckoutStep(
        ArrayData $result,
        ?Order $order = null,
        array $steps = []
    ): void {
        $names = array_keys($steps);
        $position = array_search(self::STEP, $names, true);
        if ($position === false || !$order instanceof Order || $order->DeliveryMeetsMinimum()) {
            return;
        }
        $current = array_search((string) $result->getField('Step'), $names, true);
        if ($current === false || $current > $position) {
            $result->setField('Step', self::STEP);
        }
    }

    /**
     * On the card of a delivery method in silvershop-suite/storefront-components: how much to add.
     *
     * @param string $html
     * @param mixed $method
     */
    protected function updateSilverShopShippingCard(&$html, $method): void
    {
        $order = ShoppingCart::curr();
        if (!$method instanceof DeliveryZoneShippingMethod || !$order instanceof Order) {
            return;
        }
        $message = $method->getMinimumOrderMessage((float) $order->SubTotal());
        if ($message !== '') {
            $html .= '<span class="silvershop-checkout-option__description">' . Convert::raw2xml($message) . '</span>';
        }
    }

    /**
     * Above the options on the one-page form of silvershop-suite/storefront-components, for the address as the form
     * shows it.
     *
     * @param iterable<ShippingMethod> $options the methods offered for it
     */
    protected function updateSilverShopShippingNotice(string &$notice, Address $address, iterable $options): void
    {
        // Something is said already: nothing at all is offered for this address.
        if ($notice === '' && $this->isKnown($address) && $this->isOutOfArea($options)) {
            $notice = $this->outOfArea();
        }
    }

    /**
     * What to say above the methods in the delivery step, or '' when there is nothing to say.
     */
    private function notice(Order $order): string
    {
        $address = $order->getShippingAddress();
        if (!$address?->exists()) {
            return '';
        }
        $options = $order->getShippingEstimates();
        if ($this->isOutOfArea($options)) {
            return $this->outOfArea();
        }

        $subtotal = (float) $order->SubTotal();
        $closest = null;
        foreach ($options as $method) {
            if (!$method instanceof DeliveryZoneShippingMethod) {
                continue;
            }
            if ($method->meetsMinimumOrder($subtotal)) {
                return '';
            }
            if ($closest === null || $method->MinOrderAmount < $closest->MinOrderAmount) {
                $closest = $method;
            }
        }

        return $closest === null || $this->hasCards() ? '' : $closest->getMinimumOrderMessage($subtotal);
    }

    /**
     * The shop delivers itself, but nothing goes to this address: no local delivery and no carrier, only a pickup or
     * nothing at all.
     *
     * @param iterable<ShippingMethod> $options the methods offered for the address
     */
    private function isOutOfArea(iterable $options): bool
    {
        $zones = DeliveryZones::singleton();
        foreach ($options as $method) {
            if (!$zones->isPickup($method)) {
                return false;
            }
        }

        return DeliveryZoneShippingMethod::get()->filter('Enabled', 1)->exists();
    }

    /**
     * Enough of the address is filled in to tell: the zones go by postcode, and some countries have none.
     */
    private function isKnown(Address $address): bool
    {
        return $address->exists() || trim((string) $address->PostalCode) !== '' || $address->validate()->isValid();
    }

    private function outOfArea(): string
    {
        return _t(self::class . '.OutOfArea', "Sorry, we don't deliver to this address.");
    }

    /**
     * The methods are shown as cards, which say it themselves.
     */
    private function hasCards(): bool
    {
        $part = 'SilverShop\\StorefrontComponents\\Checkout\\CheckoutPart';

        return class_exists($part) && $part::isEnabled();
    }
}
