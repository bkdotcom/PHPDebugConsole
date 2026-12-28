<?php

namespace bdk\I18n;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Format a date/time value
 */
abstract class AbstractDateTimeFormatter
{
    /** @var array<string,string> */
    private static $icuToPhpMap = array( // @phpcs:ignore SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys
        // Year
        'yyyy' => 'Y', 'yyy' => 'Y', 'y' => 'Y', // 2026
        'yy' => 'y',                             // 26
        // Month (L = standalone month in ICU)
        'MMMM' => 'F', 'LLLL' => 'F',   // September
        'MMM' => 'M', 'LLL' => 'M',     // Sep
        'MM' => 'm', 'LL' => 'm',        // 09
        'M' => 'n', 'L' => 'n',         // 9
        // Day of month
        'dd' => 'd',                    // 09
        'd' => 'j',                     // 9
        'EEEE' => 'l', 'cccc' => 'l',   // Wednesday
        'EEE' => 'D', 'EE' => 'D', 'E' => 'D', 'ccc' => 'D', // Wed
        // Day of Year
        'D' => 'z',                     // 0 - 365
        // Week
        'ww' => 'W', 'w' => 'W',        // 0 - 52
        // AM/PM
        'a' => 'A',
        // Hour
        'HH' => 'H',                    // 08 24-hr padded
        'H' => 'G',                     // 8 24-hr not padded
        'hh' => 'h',                    // 08 12-hr padded
        'h' => 'g',                     // 8 12-hr not padded
        // Minute
        'mm' => 'i', 'm' => 'i',
        // Seconds
        'ss' => 's', 's' => 's',        // seconds
        'SSS' => 'v',                   // milliseconds
        'SSSSSS' => 'u',                // microseconds
        // Timezone
        'vv' => 'e',                            // IANA identifier: America/Chicago
        'zzzz' => 'T',                          // Central Standard Time (but we'll return CST)
        'zzz' => 'T', 'zz' => 'T', 'z' => 'T',  // CST
        'XXX' => 'P', 'xxx' => 'P',             // -06:00
        'XX' => 'O', 'xx' => 'O', 'Z' => 'O',   // -0600
    );

    /**
     * Format a date/time value
     *
     * note: if dateTime value is passed as a DateTime object, the timezone property will be ignored.  Pass timezone property to specify timezone.
     *
     * @param DateTimeInterface|numeric $dateTime   DateTimeInterface object or Unix timestamp
     * @param string                    $icuPattern ICU date/time format pattern
     * @param DateTimeZone|string|null  $timezone   Timezone for the formatted date
     *
     * @return string
     */
    public static function format($dateTime, $icuPattern, $timezone = null)
    {
        $phpPattern = self::icuToPhpFormat($icuPattern);

        $isDateTime = $dateTime instanceof DateTime || $dateTime instanceof DateTimeImmutable;
        $dateTime = $isDateTime
            ? clone $dateTime
            : new \DateTime('@' . $dateTime); // Create DateTime from timestamp

        if ($timezone === null) {
            $timezone = \date_default_timezone_get();
        }
        $timeZone = $timezone instanceof DateTimeZone
            ? $timezone
            : new DateTimeZone($timezone);

        $dateTime = $dateTime->setTimezone($timeZone);
        return $dateTime->format($phpPattern);
    }

    /**
     * Converts an ICU date format pattern to a PHP date format pattern.
     *
     * Example:
     * echo icuToPhpDateFormat("EEEE, MMMM d, yyyy 'at' h:mm a z");
     * Output: l, F j, Y \a\t g:i A T
     *
     * 1. Single quotes (') escape literal text: In ICU, 'at' outputs the literal word at, and '' outputs a literal single quote '. In PHP date(), every literal letter must be escaped with a backslash (\a\t).
     * 2. Repeated letters form a single token: ICU groups identical consecutive letters (yyyy, MMM, dd), whereas PHP uses single characters (Y, M, d).
     *
     * @param string $icuPattern ICU datetime pattern
     *
     * @return string
     */
    public static function icuToPhpFormat($icuPattern)
    {
        $phpFormat = '';
        $length = \strlen($icuPattern);
        $icuPattern .= ' '; // Add a space to handle the last token
        $inQuotes = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $icuPattern[$i];
            switch (true) {
                case $char === "'":
                    $phpFormat .=  self::handleQuote($icuPattern, $i, $inQuotes);
                    break;
                case $inQuotes:
                    // Escape any ASCII letter so PHP date() treats it as literal text
                    $phpFormat .= \ctype_alpha($char) ? '\\' . $char : $char;
                    break;
                case \ctype_alpha($char) === false:
                    $phpFormat .= $char;
                    break;
                default:
                    $phpFormat .= self::icuTokenToPhpFormat($icuPattern, $i, $length);
                    break;
            }
        }

        return $phpFormat;
    }

    /**
     * Handles ICU single-quote escaping.
     *
     * @param string $icuPattern ICU datetime pattern
     * @param int    $index      Current pattern index
     * @param bool   $inQuotes   Whether the current position is inside quoted text
     *
     * @return string
     */
    private static function handleQuote($icuPattern, &$index, &$inQuotes)
    {
        if ($icuPattern[$index + 1] === "'") {
            // Two consecutive single quotes represent a literal single quote
            $index++;
            return "'";
        }
        $inQuotes = !$inQuotes;
        return '';
    }

    /**
     * Converts an ICU token to its PHP date() equivalent.
     *
     * @param string $icuPattern ICU datetime pattern
     * @param int    $index      Current pattern index
     * @param int    $length     Pattern length
     *
     * @return string
     */
    private static function icuTokenToPhpFormat($icuPattern, &$index, $length)
    {
        // Group consecutive identical ASCII letters into one ICU token
        $char = $icuPattern[$index];
        $token = $char;
        while ($index + 1 < $length && $icuPattern[$index + 1] === $char) {
            $token .= $icuPattern[++$index];
        }

        return isset(self::$icuToPhpMap[$token])
            ? self::$icuToPhpMap[$token]
            : \preg_replace('/([a-zA-Z])/', '\\\\$1', $token); // Escape unknown tokens as literal characters
    }
}
