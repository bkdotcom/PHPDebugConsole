<?php

/**
 * @package   bdk/i18n
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2025-2026 Brad Kent
 * @since     1.0
 */

namespace bdk\I18n;

use bdk\I18n\DateFormatter;
use bdk\I18n\NumberFormatter;
use bdk\I18n\TimeFormatter;
use DomainException;

/**
 * Parse ICU tokens
 */
class TokenParser
{
    /** @var string */
    private $locale;

    /** @var string */
    private $stringInvalidPattern = 'Message pattern is invalid.';

    /** @var array info for current tokenization */
    private $tokenizeInfo = array();

    /**
     * Constructor
     *
     * @param string $locale The locale to use when formatting arguments
     *
     * @throws DomainException
     */
    public function __construct($locale)
    {
        $this->locale = $locale;
    }

    /**
     * Parse message ("pattern") tokens and return finished ("formatted") message
     *
     * @param array $tokens tokens to parse
     * @param array $values substitution values
     *
     * @return string
     */
    public function parseTokens(array $tokens, array $values)
    {
        return \implode('', \array_map(function ($token) use ($values) {
            return \is_array($token)
                ? $this->parseToken($token, $values)
                : $token;
        }, $tokens));
    }

    /**
     * Split pattern into tokens
     *
     * @param string $pattern The pattern/message string
     *
     * @return array
     *
     * @throws DomainException
     */
    public function tokenizePattern($pattern)
    {
        $regex = '/(\')?([{}\'])/';
        $this->tokenizeInfo = array(
            'depth' => 0,
            'inQuotedString' => false,
            'offset' => 0,
            'openPos' => 0, // keep track of zero-depth open bracket position
            'pattern' => $pattern,
            'token' => '',
            'tokens' => [],
        );
        while (\preg_match($regex, $pattern, $matches, PREG_OFFSET_CAPTURE, $this->tokenizeInfo['offset']) && $this->tokenizeInfo['depth'] > -1) {
            $this->tokenizePatternRegexMatch($matches);
        }
        $tokens = $this->tokenizeInfo['tokens'];
        if ($this->tokenizeInfo['offset'] < \strlen($pattern)) {
            $tokens[] = $this->tokenizeInfo['token'] . \substr($pattern, $this->tokenizeInfo['offset']);
        }
        if ($this->tokenizeInfo['depth'] !== 0) {
            throw new DomainException($this->stringInvalidPattern);
        }
        return $tokens;
    }

    /**
     * Assert plural/select selector / message is valid
     *
     * @param string $selector selector
     * @param array  $message  replacement message
     *
     * @return void
     *
     * @throws DomainException
     */
    private function assertPluralSelect($selector, $message)
    {
        if (empty($selector) || \is_array($selector) || !\is_array($message)) {
            throw new DomainException($this->stringInvalidPattern);
        }
    }

    /**
     * Parses pattern based on ICU grammar.
     *
     * @param array $token  parsed token
     * @param array $values The substitution values to insert into the format string
     *
     * @return string
     *
     * @throws DomainException
     *
     * @see http://icu-project.org/apiref/icu4c/classMessageFormat.html#details
     */
    private function parseToken(array $token, array $values)
    {
        $param = $token[0];
        if (!isset($values[$param])) {
            return '{' . $param . '}';
        }
        $return = $this->parseTokenType($token, $values[$param]);
        if ($return === false) {
            throw new DomainException($this->stringInvalidPattern);
        }
        return $this->parseTokens($this->tokenizePattern($return), $values);
    }

    /**
     * Parse plural token
     *
     * http://icu-project.org/apiref/icu4c/classicu_1_1PluralFormat.html
     *   pluralStyle = [offsetValue] (selector '{' message '}')+
     *   offsetValue = "offset:" number
     *   selector = explicitValue | keyword
     *   explicitValue = '=' number  // adjacent, no white space in between
     *   keyword = [^[[:Pattern_Syntax:][:Pattern_White_Space:]]]+
     *   message: see MessageFormat
     *
     * @param string $value Argument value
     * @param array  $token The plural token
     *
     * @return string|false
     *
     * @throws DomainException
     */
    private function parseTokenPlural($value, array $token)
    {
        if (!isset($token[2])) {
            throw new DomainException($this->stringInvalidPattern);
        }
        $plural = $this->tokenizePattern($token[2]);
        $offset = 0;
        if (\strncmp(\trim($plural[0]), 'offset:', 7) === 0) {
            $selector = \trim($plural[0]);
            $pos = \strpos(\str_replace(["\n", "\r", "\t"], ' ', $selector), ' ', 7);
            $offset = (int) \trim(\substr($selector, 7, $pos - 7));
            $plural[0] = \trim(\substr($selector, 1 + $pos, \strlen($selector)));
        }
        $count = \count($plural);
        for ($i = 0; $i + 1 < $count; $i += 2) {
            $this->assertPluralSelect($plural[$i], $plural[$i + 1]);
            if ($this->testPluralSelector(\trim($plural[$i]), $value, $offset)) {
                // @todo handle escaped #'s
                return \implode(',', \str_replace('#', $value - $offset, $plural[$i + 1]));
            }
        }
        return false;
    }

    /**
     * Parse select token
     *
     * http://icu-project.org/apiref/icu4c/classicu_1_1SelectFormat.html
     * selectStyle = (selector '{' message '}')+
     *
     * @param string $value Argument value
     * @param array  $token The select token
     *
     * @return string|false
     *
     * @throws DomainException
     */
    private function parseTokenSelect($value, array $token)
    {
        if (!isset($token[2])) {
            throw new DomainException($this->stringInvalidPattern);
        }
        $select = $this->tokenizePattern($token[2]);
        $count = \count($select);
        for ($i = 0; $i + 1 < $count; $i += 2) {
            $this->assertPluralSelect($select[$i], $select[$i + 1]);
            $selector = \trim($select[$i]);
            if ($selector === $value || $selector === 'other') {
                return \implode(',', $select[$i + 1]);
            }
        }
        return false;
    }

    /**
     * Parse the given token type
     *
     * @param array $token parsed token
     * @param mixed $value the substitution value passed in the args array
     *
     * @return string
     *
     * @throws DomainException
     */
    private function parseTokenType(array $token, $value)
    {
        $type = isset($token[1]) ? $token[1] : 'none';
        switch ($type) {
            case 'date':
                $format = isset($token[2]) ? $token[2] : 'medium';
                return DateFormatter::format($value, $format);

            case 'none':
                return $value;

            case 'number':
                $style = isset($token[2]) ? $token[2] : null;
                $formatter = new NumberFormatter($this->locale);
                return $formatter->format($value, $style);

            case 'plural':
                return $this->parseTokenPlural($value, $token);

            case 'select':
                return $this->parseTokenSelect($value, $token);

            case 'time':
                $format = isset($token[2]) ? $token[2] : 'medium';
                return TimeFormatter::format($value, $format);

            default:
                // 'spellout':
                // 'ordinal':
                // 'duration':
                // 'choice':
                // 'selectordinal':
        }
        throw new DomainException(\sprintf('Unsupported %s format and/or the PHP intl extension is required.', $type));
    }

    /**
     * Test if plural selector matches value
     *
     * @param string $selector plural selector
     * @param int    $value    Argument value
     * @param int    $offset   plural offset
     *
     * @return bool
     */
    private function testPluralSelector($selector, $value, $offset)
    {
        if ($selector[0] === '=') {
            return (int) \substr($selector, 1, \strlen($selector)) === $value;
        }
        switch ($selector) {
            case 'zero':
                return $value - $offset === 0;
            case 'one':
                return $value - $offset === 1;
            // two
            // few
            // many
            case 'other':
                return true;
        }
    }

    /**
     * Process tokenization regex matches
     *
     * @param array $matches regex matches
     *
     * @return void|null
     */
    private function tokenizePatternRegexMatch(array $matches)
    {
        $substrStart = $this->tokenizeInfo['offset'];
        $this->tokenizeInfo['offset'] = $matches[2][1] + 1; // new offset for next preg_match
        $char = $matches[2][0];
        $isApostrophe = $char === '\'';
        $isEscaped = $matches[1][0] !== '';
        $len = $this->tokenizeInfo['offset'] - $substrStart - 1;
        switch (true) {
            case $isEscaped:
                $this->tokenizeInfo['inQuotedString'] = $this->tokenizeInfo['inQuotedString'] || $isApostrophe === false;
                $this->tokenizeInfo['token'] .= \substr($this->tokenizeInfo['pattern'], $substrStart, $len - 1) . $char;
                break;
            case $this->tokenizeInfo['inQuotedString']:
                // if we're in quoted string, don't treat { or } as special
                if ($isApostrophe) {
                    // unquoted apostrophe.. end of quoted string
                    $this->tokenizeInfo['inQuotedString'] = false;
                    $char = '';
                }
                // fall through
            case $isApostrophe:
                $this->tokenizeInfo['token'] .= \substr($this->tokenizeInfo['pattern'], $substrStart, $len) . $char;
                break;
            case $char === '{':
                return $this->tokenizeBracketOpen($substrStart, $len);
            case $char === '}':
                return $this->tokenizeBracketClose();
        }
    }

    /**
     * Handle open bracket ("{") found
     *
     * @param int $substrStart where to start substr
     * @param int $len         length of substr
     *
     * @return void
     */
    private function tokenizeBracketOpen($substrStart, $len)
    {
        if ($this->tokenizeInfo['depth'] === 0) {
            $this->tokenizeInfo['openPos'] = $this->tokenizeInfo['offset'];
            $this->tokenizeInfo['token'] .= \substr($this->tokenizeInfo['pattern'], $substrStart, $len);
            $this->tokenizeInfo['tokens'][] = $this->tokenizeInfo['token'];
            $this->tokenizeInfo['token'] = '';
        }
        $this->tokenizeInfo['depth']++;
    }

    /**
     * Handle close bracket ("}") found
     *
     * @return void
     */
    private function tokenizeBracketClose()
    {
        $this->tokenizeInfo['depth']--;
        if ($this->tokenizeInfo['depth'] === 0) {
            $len = $this->tokenizeInfo['offset'] - 1 - $this->tokenizeInfo['openPos'];
            $token = \substr($this->tokenizeInfo['pattern'], $this->tokenizeInfo['openPos'], $len);
            $this->tokenizeInfo['tokens'][] = \array_map('trim', \explode(',', $token, 3));
        }
    }
}
