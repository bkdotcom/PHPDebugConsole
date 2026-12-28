<?php

/**
 * @package   bdk/i18n
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2025-2026 Brad Kent
 * @since     1.0
 */

namespace bdk\I18n;

use bdk\I18n\TokenParser;
use DomainException;

/*
 * Copyright © 2008 by Yii Software LLC (http://www.yiisoft.com)
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions
 * are met:
 *
 *  * Redistributions of source code must retain the above copyright
 *    notice, this list of conditions and the following disclaimer.
 *  * Redistributions in binary form must reproduce the above copyright
 *    notice, this list of conditions and the following disclaimer in
 *    the documentation and/or other materials provided with the
 *    distribution.
 *  * Neither the name of Yii Software LLC nor the names of its
 *    contributors may be used to endorse or promote products derived
 *    from this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS
 * "AS IS" AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT
 * LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS
 * FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE
 * COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR ANY DIRECT, INDIRECT,
 * INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES (INCLUDING,
 * BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
 * LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT
 * LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN
 * ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE
 * POSSIBILITY OF SUCH DAMAGE.
 *
 * Originally forked from
 * https://github.com/symfony/polyfill-intl-messageformatter/blob/1.x/MessageFormatter.php
 *
 * Originally forked from
 * https://github.com/yiisoft/yii2/blob/2.0.15/framework/i18n/MessageFormatter.php
 */

/**
 * A polyfill implementation of the MessageFormatter class provided by the intl extension.
 *
 * It only supports the following message formats:
 *  * number formatting
 *  * plural formatting for english ('one' and 'other' selectors)
 *  * date and time formatting (english only)
 *  * select format
 *  * simple parameters
 *
 * @author Alexander Makarov <sam@rmcreative.ru>
 * @author Carsten Brandt <mail@cebe.cc>
 * @author Nicolas Grekas <p@tchwork.com>
 * @author Brad Kent <bkfake.github@yahoo.com
 *
 * @internal
 */
class MessageFormatter
{
    /** @var int */
    private $errorCode = 0;

    /** @var string */
    private $errorMessage = '';

    /** @var string */
    private $locale;

    /** @var string */
    private $pattern;

    /** @var array */
    private $tokens;

    /** @var string */
    private $stringInvalidPattern = 'Message pattern is invalid.';

    /** @var TokenParser */
    private $tokenParser;

    /**
     * Constructor
     *
     * @param string $locale  The locale to use when formatting arguments
     * @param string $pattern The pattern string to stick arguments into
     *
     * @throws DomainException
     */
    public function __construct($locale, $pattern)
    {
        $this->locale = $locale;
        $this->tokenParser = new TokenParser($locale);
        if (!$this->setPattern($pattern)) {
            throw new DomainException($this->stringInvalidPattern);
        }
    }

    /**
     * Constructs a new Message Formatter
     *
     * @param string $locale  The locale to use when formatting arguments
     * @param string $pattern The pattern string to stick arguments into
     *
     * @return static|null
     */
    public static function create($locale, $pattern)
    {
        $formatter = new static($locale, '-');
        return $formatter->setPattern($pattern) ? $formatter : null;
    }

    /**
     * Format the message
     *
     * @param array $values Arguments to insert into the format string
     *
     * @return string|false
     */
    public function format(array $values)
    {
        $this->errorCode = 0;
        $this->errorMessage = '';

        try {
            return $this->tokenParser->parseTokens($this->tokens, $values);
        } catch (DomainException $e) {
            $this->errorCode = -1;
            $this->errorMessage = $e->getMessage();
            return false;
        }
    }

    /**
     * Quick format message
     *
     * @param string $locale  The locale to use for formatting locale-dependent parts
     * @param string $pattern The pattern string to insert things into
     * @param array  $values  The array of values to insert into the format string
     *
     * @return string|false
     */
    public static function formatMessage($locale, $pattern, $values)
    {
        $formatter = self::create($locale, $pattern);
        return $formatter !== null
            ? $formatter->format($values)
            : false;
    }

    /**
     * Get the error code from last operation
     *
     * @return int
     */
    public function getErrorCode()
    {
        return $this->errorCode;
    }

    /**
     * Get the error text from the last operation
     *
     * @return string
     */
    public function getErrorMessage()
    {
        return $this->errorMessage;
    }

    /**
     * Get the locale for which the formatter was created
     *
     * @return string
     */
    public function getLocale()
    {
        return $this->locale;
    }

    /**
     * Get the pattern used by the formatter
     *
     * @return string
     */
    public function getPattern()
    {
        return $this->pattern;
    }

    /**
     * Parse input string according to pattern
     *
     * @param string $string The string to parse
     *
     * @return false Polyfill does not support this method
     */
    public function parse($string) // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
    {
        $this->errorCode = -1;
        $this->errorMessage = \sprintf('The PHP intl extension is required to use "MessageFormatter::%s()".', __FUNCTION__);
        return false;
    }

    /**
     * Quick parse input string
     *
     * @param string $locale  The locale to use for parsing locale-dependent parts
     * @param string $pattern The pattern with which to parse the message.
     * @param string $message The string to parse, conforming to the pattern.
     *
     * @return false Polyfill does not support this method
     */
    public static function parseMessage($locale, $pattern, $message) // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
    {
        return false;
    }

    /**
     * Set the pattern used by the formatter
     *
     * @param string $pattern The pattern string to use in this message formatter
     *
     * @return bool
     */
    public function setPattern($pattern)
    {
        try {
            $this->tokens = $this->tokenParser->tokenizePattern($pattern);
            $this->pattern = $pattern;
        } catch (DomainException $e) {
            return false;
        }
        return true;
    }
}
