<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Model;

use SilverShop\DeliveryZones\Service\DeliveryZones;
use SilverShop\Model\Address;
use SilverShop\ORM\FieldType\ShopCurrency;
use SilverShop\Shipping\Model\ZonedShippingMethod;
use SilverShop\Shipping\Model\ZonedShippingRate;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldDataColumns;

/**
 * Delivery by the shop itself: where (zones), what it costs (a rate per zone) and from which order amount.
 *
 * It is a {@link ZonedShippingMethod}, so zones, rates, the checkout and the CMS are silvershop/shipping's. It adds:
 *
 * - postcodes as a shop thinks of them: a range, or only the first part ({@see DeliveryZones});
 * - a minimum order. Below it the method is still shown, with how much to add, but the order can't be placed with it.
 *   It never changes the total, and pickup stays available.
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
     * The lowest rate for the zones this address is in, or null when the shop doesn't deliver there.
     *
     * As {@link ZonedShippingMethod::calculateRate()}, with the zones found by {@see DeliveryZones}.
     */
    public function calculateRate(ShippingPackage $package, Address $address): float|int|null
    {
        $zones = DeliveryZones::singleton()->matching($address, $this->Rates()->column('ZoneID'));
        if ($zones !== []) {
            foreach ($this->Rates()->filter('ZoneID', $zones)->sort('Rate') as $rate) {
                if ($this->isRateFor($rate, $package)) {
                    return $this->CalculatedRate = (float) $rate->Rate;
                }
            }
        }

        return $this->CalculatedRate = null;
    }

    /**
     * A rate without limits always applies; otherwise the package has to be within one of its limits.
     */
    private function isRateFor(ZonedShippingRate $rate, ShippingPackage $package): bool
    {
        $isUnlimited = true;
        foreach (['Weight', 'Volume', 'Value', 'Quantity'] as $limit) {
            $min = (float) $rate->getField($limit . 'Min');
            $max = (float) $rate->getField($limit . 'Max');
            if ($min === 0.0 && $max === 0.0) {
                continue;
            }
            $isUnlimited = false;
            $actual = (float) $package->{strtolower($limit)}();
            if ($max > 0 && $min >= 0 && $min < $max && $actual >= $min && $actual <= $max) {
                return true;
            }
        }

        return $isUnlimited;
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

        $fields->dataFieldByName('MinOrderAmount')?->setDescription(_t(
            self::class . '.MinOrderAmountDesc',
            'From this amount the shop delivers: the products, before discount and delivery costs. Below it the checkout '
            . 'says how much to add. 0 = no minimum. For another minimum in another zone, add a second method.'
        ));

        // The zone by its name instead of its number.
        $rates = $fields->dataFieldByName('Rates');
        if ($rates instanceof GridField) {
            $columns = $rates->getConfig()->getComponentByType(GridFieldDataColumns::class);
            if ($columns instanceof GridFieldDataColumns) {
                $shown = $columns->getDisplayFields($rates);
                unset($shown['ZoneID']);
                $columns->setDisplayFields(['Zone.Name' => _t(self::class . '.Zone', 'Zone')] + $shown);
            }
        }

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
