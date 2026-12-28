<?php

namespace bdk\I18n;

use DateTimeInterface;
use DateTimeZone;

/**
 * Format a date
 */
class DateFormatter extends AbstractDateTimeFormatter
{
    /** @var array<string,string> */
    private static $predefinedFormats = array(
        'full'   => 'EEEE, MMMM d, yyyy', // Wednesday, December 9, 2026
        'long'   => 'MMMM d, yyyy',       // December 9, 2026
        'medium' => 'MMM d, yyyy',        // Dec 9, 2026
        'short'  => 'M/d/yy',             // 12/9/26
    );

    /**
     * Format a date value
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
