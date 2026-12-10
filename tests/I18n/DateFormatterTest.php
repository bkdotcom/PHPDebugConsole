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

    public static function providerFormat()
    {
        $dateTime = new \DateTimeImmutable('2026-12-09 14:30:00.123456', new \DateTimeZone('America/New_York'));
        $timestamp = $dateTime->getTimestamp();
        $tz = 'America/Chicago';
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
}
