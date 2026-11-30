<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.3
 */

namespace bdk\Utility\PhpDoc;

use bdk\Utility\ArrayUtil;
use bdk\Utility\Reflection;
use Reflector;

/**
 * PhpDoc parsing helper methods
 *
 * @psalm-import-type TagInfo from \bdk\Utility\PhpDoc
 */
class Helper
{
    /** @var array<string,mixed> */
    protected $cfg = array();

    /**
     * Constructor
     *
     * @param array<string,mixed> $cfg Configuration
     */
    public function __construct(array $cfg = array())
    {
        $this->cfg = \array_merge(array(
            'sanitizer' => ['bdk\Utility\HtmlSanitize', 'sanitize'],
        ), $cfg);
    }

    /**
     * Get all ancestor reflectors that phpDoc may inherit from
     *
     * @param Reflector $reflector Reflector instance
     *
     * @return array
     */
    public function getInheritanceChain(Reflector $reflector)
    {
        $what = Reflection::getReflectorType($reflector);

        $reflectionClass = \method_exists($reflector, 'getDeclaringClass')
            ? $reflector->getDeclaringClass()
            : $reflector;
        $reflectionInterfaces = \array_values($reflectionClass->getInterfaces());

        $reflectionClasses = [];
        while ($reflectionClass = $reflectionClass->getParentClass()) {
            $reflectionClasses[] = $reflectionClass;
        }
        $reflectionClasses = \array_merge($reflectionClasses, $reflectionInterfaces);
        return $what === 'class'
            ? $reflectionClasses
            : $this->getInheritanceChainMpc($what, $reflector->getName(), $reflectionClasses);
    }

    /**
     * Test for "emptiness"
     *
     * An array containing only empty values is also considered empty
     *
     * @param string|array $value Value to test
     *
     * @return bool
     */
    public static function isNotEmpty($value)
    {
        return \is_array($value)
            ? \array_filter($value, __METHOD__) !== array()
            : \strlen((string) $value) > 0;
    }

    /**
     * Split description and summary
     *
     * @param string $comment Beginning of doc comment
     *
     * @return array{desc?:string,summary?:string}
     */
    public static function parseDescSummary($comment)
    {
        /*
            Do some string replacement
        */
        $comment = \preg_replace('/^\\\@/m', '@', $comment);
        $comment = \str_replace('{@*}', '*/', $comment);
        /*
            split into summary & description
            summary ends with empty whitespace line or "." followed by \n
        */
        $split = \preg_split('/(\.[\r\n]+|[\r\n]{2})/', $comment, 2, PREG_SPLIT_DELIM_CAPTURE);
        $split = \array_replace(['', '', ''], $split);
        // assume that summary and desc won't be "0"..  remove empty value and merge
        return \array_filter(array(
            'desc' => self::trimDesc($split[2]),
            'summary' => \trim($split[0] . $split[1]),    // split[1] is the ".\n"
        ));
    }

    /**
     * Sanitize parsed values
     *
     * @param array $parsed Parsed tags
     *
     * @return array<string,string|null>
     */
    public function sanitize(array $parsed)
    {
        return ArrayUtil::mapRecursive(function ($value, $key) {
            return \is_string($value) && \in_array($key, array('defaultValue', 'type', 'uri'), true) === false
                ? \call_user_func($this->cfg['sanitizer'], $value)
                : $value;
        }, $parsed);
    }

    /**
     * Trim leading spaces from each description line
     *
     * @param string $desc string to trim
     *
     * @return string
     */
    public static function trimDesc($desc)
    {
        $desc = \rtrim((string) $desc);
        $lines = \explode("\n", $desc);
        $leadingSpaces = array();
        $trimLineStart = 0;
        // collect leadingSpaces on non-empty lines
        foreach (\array_filter($lines) as $i => $line) {
            $leadingSpaces[$i] = \strspn($line, ' ');
        }
        if (\count($leadingSpaces) === 0) {
            // no non-empty lines
            return '';
        }
        $lines = \array_slice($lines, \key($leadingSpaces)); // start with first non-empty line
        if (\reset($leadingSpaces) === 0) {
            // first non-empty line has no leading spaces (ie a line-wrapped param description)
            $trimLineStart = 1;
            \array_shift($leadingSpaces); // don't include first line when determining trimLen
        } elseif (\min($leadingSpaces) === 4) {
            // special case where desc contains only code example(s)
            return $desc;
        }
        $trimLen = $leadingSpaces
            ? \min($leadingSpaces)
            : 0;
        for ($i = $trimLineStart, $count = \count($lines); $i < $count; $i++) {
            $lines[$i] = \substr($lines[$i], $trimLen);
        }
        return \implode("\n", $lines);
    }

    /**
     * Get inheritance chain for method, property, or constants
     *
     * @param string $what              Reflector name
     * @param string $name              Name of constant/property/method/etc
     * @param array  $reflectionClasses ReflectionClasses
     *
     * @return array
     */
    private function getInheritanceChainMpc($what, $name, array $reflectionClasses)
    {
        $chain = [];
        $hasWhat = $what === 'classConstant'
            ? 'hasConstant'
            : 'has' . \ucfirst($what);
        $getWhat = $what === 'classConstant'
            ? 'getReflectionConstant'
            : 'get' . \ucfirst($what);
        foreach ($reflectionClasses as $refClass) {
            if ($refClass->{$hasWhat}($name)) {
                $chain[] = $refClass->{$getWhat}($name);
            }
        }
        return $chain;
    }
}
