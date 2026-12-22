<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Extension;

use SilverShop\Shipping\Model\ZoneRegion;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;

/**
 * Says in the CMS which postcodes can be entered for a zone.
 *
 * @extends Extension<ZoneRegion>
 */
class ZoneRegionExtension extends Extension
{
    protected function updateCMSFields(FieldList $fields): void
    {
        $fields->dataFieldByName('PostalCode')?->setDescription(_t(
            self::class . '.PostalCodeDesc',
            'For local delivery: one or more postcodes, separated by commas. 2132 also covers 2132 AB, 2130-2139 is a '
            . 'range, 21* is everything that starts with 21 and * is everywhere. Other zoned shipping methods only '
            . 'take one exact postcode or *.'
        ));
    }
}
