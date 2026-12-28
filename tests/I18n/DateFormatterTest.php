<?php

namespace bdk\Test\I18n;

use bdk\I18n\DateFormatter;
use bdk\PhpUnitPolyfill\ExpectExceptionTrait;
use PHPUnit\Framework\TestCase;

/**
 * @covers bdk\I18n\AbstractDateTimeFormatter
 * @covers bdk\I18n\DateFormatter
 */
class DateFormatterTest extends TestCase
{
    use ExpectExceptionTrait;

    /**
     * @dataProvider providerFormat
     */
    public function testFormat($val, $pattern, $tz, $expect)
    {
        $this->assertSame($expect, DateFormatter::format($val, $pattern, $tz));
    }

    /**
     * @dataProvider providerIcuToPhpFormat
     */
    public function testIcuToPhpFormat($icu, $php)
    {
        self::assertSame($php, DateFormatter::icuToPhpFormat($icu));
    }

    public static function providerFormat()
    {
        $dateTime = new \DateTime('2026-12-09 14:30:00.123456', new \DateTimeZone('America/New_York'));
        $timestamp = $dateTime->getTimestamp();
        $tz = 'America/Chicago';
        // phpcs:ignore SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys.IncorrectKeyOrder
        return array(
            'ts.short' => [$timestamp, 'short', $tz, '12/9/26'],
            'ts.medium' => [$timestamp, 'medium', $tz, 'Dec 9, 2026'],
            'ts.long' => [$timestamp, 'long', $tz, 'December 9, 2026'],
            'ts.full' => [$timestamp, 'full', $tz, 'Wednesday, December 9, 2026'],
            'ts.specify' => [$timestamp, 'yyyy-MM-dd', $tz, '2026-12-09'],
            'dt.short' => [$dateTime, 'short', $tz, '12/9/26'],
            'dt.medium' => [$dateTime, 'medium', $tz, 'Dec 9, 2026'],
            'dt.long' => [$dateTime, 'long', $tz, 'December 9, 2026'],
            'dt.full' => [$dateTime, 'full', $tz, 'Wednesday, December 9, 2026'],
            'dt.specify' => [$dateTime, 'yyyy-MM-dd', $tz, '2026-12-09'],
            'dt.unknown' => [$dateTime, 'yyyy-MM-dd-QQQ', $tz, '2026-12-09-QQQ'],
        );
    }

    public static function providerIcuToPhpFormat()
    {
        // phpcs:ignore SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys.IncorrectKeyOrder
        return array(
            'year' => ['yyyy yyy yy y', 'Y Y y Y'],
            'month' => ['MMMM LLLL MMM LLL MM LL M L', 'F F M M m m n n'],
            'dom' => ['dd d EEEE cccc EEE EE E ccc', 'd j l l D D D D'],
            'doy' => ['D', 'z'],
            'week' => ['ww w', 'W W'],
            'ampm' => ['a', 'A'],
            'hour' => ['HH H hh h', 'H G h g'],
            'min' => ['mm m', 'i i'],
            'sec' => ['ss s SSS SSSSSS', 's s v u'],
            'tz' => ['vv zzzz zzz zz z XXX xxx XX xx Z', 'e T T T T P P O O O'],
            'Y-m-d H:i:s' => ['yyyy-MM-dd HH:mm:ss', 'Y-m-d H:i:s'],
            'quoted-literal' => ["'at'", '\a\t'],
            'quoted-apostrophe' => ["'o''clock'", '\o\'\c\l\o\c\k'],
            'escaped-quote' => ["''", "'"],
            'non-alpha' => [':/ - 123', ':/ - 123'],
            'unknown-token' => ['QQQ', '\Q\Q\Q'],
        );
    }
}
