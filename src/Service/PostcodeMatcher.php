<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Service;

use SilverShop\Shipping\Model\RegionRestriction;
use SilverStripe\Core\Injector\Injectable;

/**
 * Whether a customer's postcode is covered by what the shop entered for a zone. Spaces and capitals don't matter.
 * An entry is one or more of these, separated by commas:
 *
 * - a postcode (2132 JE), or its first part: 2132 also covers 2132 JE, 10001 also covers 10001-1234, and in the
 *   United Kingdom NE and NE17 cover NE17 7AH (but E1 doesn't cover E17);
 * - a range of numbers: 2130-2139;
 * - everything that starts with something: 21*;
 * - everywhere: * or empty.
 */
class PostcodeMatcher
{
    use Injectable;

    public function matches(string $entries, string $postcode, string $country = ''): bool
    {
        $code = $this->normalise($postcode);
        $parts = array_filter(
            array_map($this->normalise(...), preg_split('/[,;\r\n]+/', $entries) ?: []),
            static fn (string $entry): bool => $entry !== ''
        );
        if ($parts === []) {
            return true;
        }
        foreach ($parts as $entry) {
            if ($this->covers($entry, $code, $country)) {
                return true;
            }
        }

        return false;
    }

    private function covers(string $entry, string $code, string $country): bool
    {
        if ($entry === '*') {
            return true;
        }
        if ($code === '') {
            return false;
        }
        if (str_ends_with($entry, '*')) {
            return str_starts_with($code, rtrim($entry, '*'));
        }
        // Both ends as long as each other: 1000-001 (Portugal) and 12345-6789 (ZIP+4) are postcodes, not ranges.
        if (preg_match('/^(\d+)-(\d+)$/', $entry, $range) && strlen($range[1]) === strlen($range[2])) {
            $start = substr($code, 0, strlen($range[1]));

            return strlen($start) === strlen($range[1]) && ctype_digit($start)
                && (int) $start >= (int) $range[1] && (int) $start <= (int) $range[2];
        }
        if (str_replace('-', '', $entry) === str_replace('-', '', $code)) {
            return true;
        }
        if ($country === 'GB') {
            return in_array($entry, $this->britishParts($code), true);
        }

        return str_starts_with($code, $entry) && $this->isPartEnd($entry, substr($code, strlen($entry), 1));
    }

    /**
     * The first part of a postcode ends where a hyphen follows, or where digits change to letters or back.
     */
    private function isPartEnd(string $entry, string $next): bool
    {
        return $next === '-' || ctype_digit(substr($entry, -1)) !== ctype_digit($next);
    }

    /**
     * The area and district of a British postcode: NE and NE17 for NE17 7AH.
     *
     * @return array<int, string>
     */
    private function britishParts(string $code): array
    {
        $parts = RegionRestriction::parse_uk_postcode($code);
        if (empty($parts['validate'])) {
            return [];
        }
        $district = (string) $parts['prefix'];

        return [(string) preg_replace('/[^A-Z].*$/', '', $district), $district];
    }

    private function normalise(string $value): string
    {
        // A range pasted from a text may have an en dash.
        return mb_strtoupper((string) preg_replace('/\s+/u', '', str_replace('–', '-', $value)));
    }
}
