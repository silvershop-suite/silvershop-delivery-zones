<?php

declare(strict_types=1);

namespace SilverShop\DeliveryZones\Tests\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use SilverShop\DeliveryZones\Service\PostcodeMatcher;
use SilverStripe\Dev\SapphireTest;

class PostcodeMatcherTest extends SapphireTest
{
    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3?: string}>
     */
    public static function postcodes(): array
    {
        return [
            'as entered' => ['2132 JE', '2132 JE', true],
            'typed without the space' => ['2132 JE', '2132JE', true],
            'entered without the space' => ['2132JE', '2132 je', true],
            'another postcode' => ['2132 JE', '2132 JF', false],
            'only the digits' => ['2132', '2132 JE', true],
            'only the digits, another' => ['2132', '2133 JE', false],
            'the digits of a longer number' => ['2132', '21321', false],
            'range, first' => ['2130-2139', '2130 AA', true],
            'range, last' => ['2130-2139', '2139ZZ', true],
            'range, before' => ['2130-2139', '2129 ZZ', false],
            'range, after' => ['2130-2139', '2140 AA', false],
            'range with spaces and a dash' => ['2130 – 2139', '2135 AA', true],
            'range, five digits' => ['10115-10249', '10117', true],
            'range, postcode too short' => ['10115-10249', '101', false],
            'starts with' => ['21*', '2199 ZZ', true],
            'starts with, another' => ['21*', '2299 ZZ', false],
            'list, last one' => ['1011 AB, 2130-2139', '2132 JE', true],
            'list, none' => ['1011 AB, 2130-2139', '1011 AC', false],
            'everywhere' => ['*', '9999 ZZ', true],
            'empty is everywhere' => ['', '9999 ZZ', true],
            'everywhere, no postcode typed' => ['*', '', true],
            'no postcode typed' => ['2132', '', false],
            'ZIP code covers ZIP+4' => ['10001', '10001-1234', true],
            'ZIP+4 is not a range' => ['10001-1234', '10500', false],
            'Portugal, with the hyphen' => ['1000-001', '1000001', true],
            'Portugal, is not a range' => ['1000-001', '1000-002', false],
            'Portugal, first part' => ['1000', '1000-002', true],
            'Canada, first part' => ['K1A', 'K1A 0B1', true, 'CA'],
            'United Kingdom, area' => ['NE', 'NE17 7AH', true, 'GB'],
            'United Kingdom, district' => ['NE17', 'ne177ah', true, 'GB'],
            'United Kingdom, whole' => ['NE17 7AH', 'NE177AH', true, 'GB'],
            'United Kingdom, one digit' => ['E1', 'E1 6AN', true, 'GB'],
            'United Kingdom, not a longer district' => ['E1', 'E17 6AN', false, 'GB'],
            'United Kingdom, not a district with a letter' => ['E1', 'E1W 1AA', false, 'GB'],
            'United Kingdom, not another area' => ['N', 'NE17 7AH', false, 'GB'],
            'United Kingdom, not a postcode' => ['NE17', 'nowhere', false, 'GB'],
        ];
    }

    #[DataProvider('postcodes')]
    public function testMatches(string $entry, string $typed, bool $expected, string $country = 'NL'): void
    {
        $this->assertSame($expected, PostcodeMatcher::singleton()->matches($entry, $typed, $country));
    }
}
