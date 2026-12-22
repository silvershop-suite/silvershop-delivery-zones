<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Service;

use SilverShop\DeliveryZones\Model\DeliveryZoneShippingMethod;
use SilverShop\Model\Address;
use SilverShop\Shipping\Model\ZonedShippingRate;
use SilverShop\Shipping\Model\ZoneRegion;
use SilverStripe\Core\Injector\Injectable;

/**
 * Finds the zones an address is in. Country, state and city are matched as silvershop/shipping does; the postcode by
 * {@see PostcodeMatcher}, which takes ranges and first parts as well.
 */
class DeliveryZones
{
    use Injectable;

    /**
     * The IDs of the zones (of the ones given) this address is in.
     *
     * @param array<int, int|string> $zoneIds
     * @return array<int, int>
     */
    public function matching(Address $address, array $zoneIds): array
    {
        $zoneIds = array_filter(array_unique(array_map(intval(...), $zoneIds)));
        if ($zoneIds === []) {
            return [];
        }
        $filters = ZoneRegion::getAddressFilters($address);
        unset($filters['PostalCode:nocase']);

        $matcher = PostcodeMatcher::singleton();
        $matched = [];
        foreach (ZoneRegion::get()->filter($filters + ['ZoneID' => $zoneIds]) as $region) {
            $zoneId = (int) $region->getField('ZoneID');
            if (
                !isset($matched[$zoneId]) && $matcher->matches(
                    (string) $region->getField('PostalCode'),
                    (string) $address->PostalCode,
                    (string) $address->Country
                )
            ) {
                $matched[$zoneId] = $zoneId;
            }
        }

        return array_values($matched);
    }

    /**
     * The zones the shop delivers to itself: those with a rate on an enabled delivery method.
     *
     * @return array<int, int>
     */
    public function served(): array
    {
        $methods = DeliveryZoneShippingMethod::get()->filter('Enabled', 1)->column('ID');
        if ($methods === []) {
            return [];
        }

        return array_map(
            intval(...),
            ZonedShippingRate::get()->filter('ZonedShippingMethodID', $methods)->columnUnique('ZoneID')
        );
    }
}
