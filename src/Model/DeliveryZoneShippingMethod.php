<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Model;

use SilverShop\Model\Address;
use SilverShop\ORM\FieldType\ShopCurrency;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\Model\ZonedShippingMethod;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Forms\FieldList;

/**
 * A local-delivery shipping method.
 *
 * It is a {@link ZonedShippingMethod} subclass, so it inherits — unchanged — the postcode zone-matching
 * engine (Zone / ZoneRegion / RegionRestriction), the per-zone rate grid ({@link ZonedShippingRate}), the
 * {@link \SilverShop\Shipping\ShippingEstimator} integration, the
 * {@link \SilverShop\Shipping\ShippingFrameworkModifier} line, and the automatic listing in
 * {@link \SilverShop\Shipping\Admin\ShippingMethodAdmin}. Two things come for free from that base and realise
 * the "availability gate + per-zone fee" half of the spec:
 *
 *  - Availability gate: {@link calculateRate()} returns null when no delivery zone matches the buyer's
 *    address, so the estimator drops the method — i.e. "we don't deliver to your area" (the checkout
 *    extension turns that silent absence into an explicit message).
 *  - Per-zone fee: the matched zone's {@link ZonedShippingRate} row (a flat row with no
 *    weight/volume/value/quantity constraints, or a constrained one) supplies the delivery cost.
 *
 * What this subclass adds is the one thing the zone-rate matrix expresses only clumsily (via a vanishing
 * ValueMin row): a first-class, per-method {@link $MinOrderAmount} with a proper "add X more" message. The
 * minimum is a *gate*, not an order modifier — it never alters totals; it blocks the delivery method at
 * checkout (see {@link \SilverShop\DeliveryZones\Forms\DeliveryMinimumValidator}) while pickup, if offered,
 * stays available.
 *
 * @property float $MinOrderAmount
 */
class DeliveryZoneShippingMethod extends ZonedShippingMethod
{
    private static array $db = [
        'MinOrderAmount' => 'Currency',
    ];

    private static array $defaults = [
        'Name' => 'Local delivery',
        'Description' => 'Delivery to your area',
    ];

    private static string $table_name = 'SilverShop_DeliveryZoneShippingMethod';

    private static string $singular_name = 'Local delivery zone method';

    private static string $plural_name = 'Local delivery zone methods';

    /**
     * Guarded availability gate.
     *
     * The inherited {@link ZonedShippingMethod::calculateRate()} dereferences
     * {@link Zone::get_zones_for_address()} without a null check, which fatals for a genuinely out-of-area
     * address (the method returns null, not an empty list, when nothing matches). Out-of-area is a first-class
     * case for local delivery, so we short-circuit it to a clean null rate (→ the estimator drops the method)
     * and only delegate to the parent rate grid when a zone actually matches.
     */
    public function calculateRate(ShippingPackage $package, Address $address): float|int|null
    {
        $zones = Zone::get_zones_for_address($address);
        if ($zones === null || !$zones->exists()) {
            return $this->CalculatedRate = null;
        }

        return parent::calculateRate($package, $address);
    }

    /**
     * Whether this method enforces a minimum order subtotal.
     */
    public function hasMinimumOrder(): bool
    {
        return (float) $this->MinOrderAmount > 0;
    }

    /**
     * True when the given order subtotal satisfies this method's minimum (always true when there is no min).
     */
    public function meetsMinimumOrder(float|int $orderValue): bool
    {
        return !$this->hasMinimumOrder() || (float) $orderValue >= (float) $this->MinOrderAmount;
    }

    /**
     * How much more the buyer must add to reach the minimum (0 when there is no min, or it is already met).
     */
    public function getMinimumOrderShortfall(float|int $orderValue): float
    {
        if ($this->meetsMinimumOrder($orderValue)) {
            return 0.0;
        }

        return round((float) $this->MinOrderAmount - (float) $orderValue, 2);
    }

    /**
     * The localised "add X more for delivery" message for a given order subtotal, or '' when the minimum is
     * met / absent. Shared by the checkout validator (which blocks Continue) and the informational notice, so
     * the wording lives in exactly one place.
     */
    public function getMinimumOrderMessage(float|int $orderValue): string
    {
        if ($this->meetsMinimumOrder($orderValue)) {
            return '';
        }

        return _t(
            self::class . '.MinOrderMessage',
            'Minimum order for delivery is {min}. Please add {shortfall} more to have your order delivered.',
            [
                'min' => $this->formatAmount((float) $this->MinOrderAmount),
                'shortfall' => $this->formatAmount($this->getMinimumOrderShortfall($orderValue)),
            ]
        );
    }

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->dataFieldByName('MinOrderAmount')?->setDescription(
            _t(
                self::class . '.MinOrderAmountDesc',
                'Minimum order subtotal required for delivery in this zone. Leave at 0 for no minimum. Below it '
                . 'the delivery method is blocked at checkout with an "add X more" message (pickup, if offered, '
                . 'stays available) — it never changes the order total.'
            )
        );

        return $fields;
    }

    /**
     * Format an amount with the shop's currency presentation (mirrors {@link ShippingMethod::getTitle()}).
     */
    private function formatAmount(float $amount): string
    {
        $currency = ShopCurrency::create();
        $currency->setValue($amount);

        return (string) $currency->Nice();
    }
}
