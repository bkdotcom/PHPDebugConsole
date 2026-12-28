<?php

namespace bdk\I18n;

use DateTimeInterface;
use DateTimeZone;

/**
 * Format a time
 */
class TimeFormatter extends AbstractDateTimeFormatter
{
    /** @var array<string,string> */
    private static $predefinedFormats = array(
        'full'   => 'h:mm:ss a zzzz', // 2:30:00 PM Central Standard Time
        'long'   => 'h:mm:ss a z',    // 2:30:00 PM CST
        'medium' => 'h:mm:ss a',      // 2:30:00 PM
        'short'  => 'h:mm a',         // 2:30 PM
    );

    /**
     * Format a time value
     *
     * @param DateTimeInterface|int    $dateTime DateTimeInterface object or Unix timestamp
     * @param string                   $pattern  ICU date/time format pattern
     * @param DateTimeZone|string|null $timezone Timezone for the formatted date
     *
     * @return string
     */
    public static function format($dateTime, $pattern, $timezone = null)
    {
        if (isset(self::$predefinedFormats[$pattern])) {
            $pattern = self::$predefinedFormats[$pattern];
        }
        return parent::format($dateTime, $pattern, $timezone);
    }
}
