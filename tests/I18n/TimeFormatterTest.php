<?php

namespace bdk\Test\I18n;

use bdk\I18n\TimeFormatter;
use bdk\PhpUnitPolyfill\ExpectExceptionTrait;
use PHPUnit\Framework\TestCase;

/**
 * @covers bdk\I18n\AbstractDateTimeFormatter
 * @covers bdk\I18n\TimeFormatter
 */
class TimeFormatterTest extends TestCase
{
    use ExpectExceptionTrait;

    /**
     * @dataProvider providerFormat
     */
    public function testFormat($val, $pattern, $tz, $expect)
    {
        $this->assertSame($expect, TimeFormatter::format($val, $pattern, $tz));
    }

    public static function providerFormat()
    {
        $dateTime = new \DateTimeImmutable('2026-12-09 14:30:00.123456', new \DateTimeZone('America/New_York'));
        $timestamp = $dateTime->getTimestamp();
        $tz = 'America/Chicago';
        $tzDefault = new \DateTimeZone(date_default_timezone_get());
        return array(
            'ts.short' => [$timestamp, 'short', $tz, '1:30 PM'],
            'ts.medium' => [$timestamp, 'medium', $tz, '1:30:00 PM'],
            'ts.long' => [$timestamp, 'long', $tz, '1:30:00 PM CST'],
            'ts.full' => [$timestamp, 'full', $tz, '1:30:00 PM CST'],
            'ts.specify' => [$timestamp, 'HH:mm:ss', $tz, '13:30:00'],
            'dt.short' => [$dateTime, 'short', $tz, '1:30 PM'],
            'dt.medium' => [$dateTime, 'medium', $tz, '1:30:00 PM'],
            'dt.long' => [$dateTime, 'long', $tz, '1:30:00 PM CST'],
            'dt.full' => [$dateTime, 'full', $tz, '1:30:00 PM CST'],
            'dt.specify' => [$dateTime, 'HH:mm:ss', $tz, '13:30:00'],
            'dt.short.tz' => [$dateTime, 'short', $tzDefault, $dateTime->setTimeZone($tzDefault)->format('g:i A')],
            'dt.short-noTz' => [$dateTime, 'short', null, $dateTime->setTimeZone($tzDefault)->format('g:i A')],
            'ts.quotes' => [$timestamp, "h 'o''clock' a", $tz, "1 o'clock PM"],
        );
    }
}
