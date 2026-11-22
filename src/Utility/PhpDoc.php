<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2025 Brad Kent
 * @since     2.0
 */

namespace bdk\Utility;

use bdk\Utility\PhpDoc\Helper;
use bdk\Utility\PhpDoc\Parsers;
use bdk\Utility\PhpDoc\Type;
use bdk\Utility\Reflection;
use ReflectionMethod;
use Reflector;

/**
 * Get and parse phpDoc block
 *
 * @psalm-type TagInfo = array{
 *   className: string,
 *   elementName: string,
 *   fullyQualifyType: string,
 *   phpDoc: \bdk\Utility\PhpDoc,
 *   reflector: Reflector,
 *   tagName: string,
 *   tagStr: string,
 * }
 * @psalm-type ParserInfo array{
 *   callable?: callable|list<callable>,
 *   parts:list<string>,
 *   regex:string,
 *   tags:list<string>,
 * }
 * @psalm-type Parsed = array{
 *   desc: string,
 *   summary?: string,
 *   name?: string,
 *   ...<string,array>,
 * }
 */
class PhpDoc
{
    const FULLY_QUALIFY = 1;
    const FULLY_QUALIFY_AUTOLOAD = 2;

     /** @var list<string> */
     public $magicTags = ['method', 'property', 'property-read', 'property-write'];

    /** @var Type */
    public $type;

    /** @var int */
    protected $fullyQualifyType = 0;

    /** @var Helper */
    protected $helper;

    /** @var Parsers */
    protected $parsers;

    /** @var Reflector|null */
    protected $reflector;

    /**
     * Constructor
     *
     * @param array<string,mixed> $cfg Configuration
     */
    public function __construct(array $cfg = array())
    {
        $this->helper = new Helper($cfg);
        $this->parsers = new Parsers($this->helper);
        $this->type = new Type();
    }

    /**
     * Get comment contents
     *
     * @param Reflector|object|string $what Object, Reflector, className, or doc-block string
     *
     * @return string
     */
    public function getComment($what)
    {
        $this->reflector = Reflection::getReflector($what, true) ?: null;
        $comment = $this->reflector
            ? (\is_callable([$this->reflector, 'getDocComment'])
                ? $this->reflector->getDocComment()
                : '')
            : $what;
        if (\is_string($comment) === false) {
            return '';
        }
        // remove opening "/**" and closing "*/"
        $comment = \preg_replace('#^\s*/\*\*(.+)\*/$#s', '$1', $comment);
        // remove leading "*"s
        $comment = \preg_replace('#^[ \t]*\*[ ]?#m', '', $comment);
        return \trim($comment);
    }

    /**
     * Rudimentary doc-block parsing
     *
     * @param string|object|Reflector $what             doc-block string, object, or Reflector instance
     * @param int                     $fullyQualifyType Whether to fully qualify type(s)
     *                                                    Bitmask of FULLY_QUALIFY* constants
     * @param bool                    $sanitize         (true) Whether to sanitize comment
     * @param bool                    $inherit          (true) Whether to inherit parent values
     *
     * @return array
     *
     * @psalm-return Parsed
     */
    public function getParsed($what, $fullyQualifyType = 0, $sanitize = true, $inherit = true)
    {
        $comment = $this->getComment($what);
        return $this->parse($comment, $this->reflector, $fullyQualifyType, $sanitize, $inherit);
    }

    /**
     * PhpDoc won't be different between object instances
     *
     * Generate an identifier for what we're parsing
     *
     * @param mixed $what classname, object, or Reflector
     *
     * @return string
     *
     * @deprecated 3.6
     */
    #[\Deprecated('No replacement', '3.6')]
    public static function hash($what)
    {
        return Reflection::hash($what);
    }

    /**
     * Get default values
     *
     * @param array $parsed Parsed tags
     *
     * @return array<string,string|null>
     *
     * @psalm-return Parsed
     */
    private function getDefaultValues(array $parsed)
    {
        $default = array(
            'desc' => '',
            'summary' => '',
        );
        if ($this->reflector instanceof ReflectionMethod || !empty($parsed['param'])) {
            $default['return'] = array(
                'desc' => '',
                'type' => null,
            );
        }
        return $default;
    }

    /**
     * Get all ancestor reflectors that phpDoc may inherit from
     *
     * @param Reflector $reflector Reflector instance
     *
     * @return array
     */
    private function getInheritanceChain(Reflector $reflector)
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

    /**
     * Merge parent values
     *
     * @param array $parsed Parsed phpdoc
     *
     * @return array
     *
     * @psalm-return Parsed
     */
    private function inherit(array $parsed)
    {
        if (!$this->reflector) {
            return $parsed;
        }
        $reflectors = $this->getInheritanceChain($this->reflector);
        foreach ($reflectors as $reflector) {
            $inherited = $this->getParsed($reflector, $this->fullyQualifyType, false, false);
            $parsed['desc'] = \str_ireplace('{@inheritDoc}', $inherited['desc'], $parsed['desc']);
            $parsed = \array_filter($parsed, [__CLASS__, 'isNotEmpty']);
            $inherited = \array_filter($inherited, [__CLASS__, 'isNotEmpty']);
            // don't inherit template tags
            unset($inherited['template']);
            if (isset($parsed['package']) && isset($inherited['package']) && $parsed['package'] !== $inherited['package']) {
                unset($inherited['subpackage']);
            }
            $parsed = $this->inheritMagic($parsed, \array_intersect_key($inherited, \array_flip($this->magicTags)));
            $parsed = \array_merge($this->getDefaultValues($parsed), $inherited, $parsed);
        }
        return $parsed;
    }

    /**
     * Merge in inherited magic tags
     *
     * @param array $parsed         Parsed phpdoc
     * @param array $inheritedMagic parsed magic tags
     *
     * @return array
     *
     * @psalm-return Parsed
     */
    private function inheritMagic(array $parsed, array $inheritedMagic)
    {
        foreach ($inheritedMagic as $tagName => $info) {
            if (!isset($parsed[$tagName])) {
                $parsed[$tagName] = $info;
                continue;
            }
            $parsed[$tagName] = \array_merge($info, $parsed[$tagName]);
            foreach ($info as $name => $inheritedValues) {
                $parsedValues = $parsed[$tagName][$name];
                $parsedValues['declaredOrig'] = $inheritedValues['declaredLast'];
                if ($parsed[$tagName][$name]['declaredPrev'] === null && $parsedValues['declaredLast'] !== $inheritedValues['declaredLast']) {
                    $parsedValues['declaredPrev'] = $inheritedValues['declaredLast'];
                }
                $parsed[$tagName][$name] = $parsedValues;
            }
        }
        return $parsed;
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
    private static function isNotEmpty($value)
    {
        return \is_array($value)
            ? \array_filter($value, __METHOD__) !== array()
            : \strlen((string) $value) > 0;
    }

    /**
     * Parse comment content
     *
     * Comment has already been stripped of comment "*"s
     *
     * @param string         $comment          comment content
     * @param Reflector|null $reflector        Reflector instance
     * @param int            $fullyQualifyType Whether to fully qualify type(s)
     * @param bool           $sanitize         Whether to sanitize comment
     * @param bool           $inherit          Whether to inherit parent tags
     *
     * @return array
     *
     * @psalm-return Parsed
     */
    private function parse($comment, $reflector = null, $fullyQualifyType = 0, $sanitize = true, $inherit = true)
    {
        \bdk\Utility\PhpType::assertType($reflector, 'Reflector|null', 'reflector');

        $this->reflector = $reflector;
        $this->fullyQualifyType = $fullyQualifyType;
        list($comment, $strTags) = $this->separateComment($comment);
        $parsed = $this->helper->parseDescSummary($comment);
        $parsed = \array_filter($parsed, static function ($value) {
            return \strtolower($value) !== '{@inheritdoc}';
        });
        $parsed = \array_merge($parsed, $this->parseTags($strTags));
        $parsed = \array_merge($this->getDefaultValues($parsed), $parsed);
        if ($inherit) {
            $parsed = $this->inherit($parsed);
        }
        \ksort($parsed);
        return $sanitize
            ? $this->helper->sanitize($parsed)
            : $parsed;
    }

    /**
     * Split phpDoc comment into description/summary & tags
     *
     * @param string $comment phpDoc Comment content
     *
     * @return list<string>
     */
    private function separateComment($comment)
    {
        $matches = [];
        $strTags = '';
        if (\preg_match('/^@/m', $comment, $matches, PREG_OFFSET_CAPTURE)) {
            // we have tags
            $pos = $matches[0][1];
            $strTags = \substr($comment, $pos);
            // remove tags from comment
            $comment = $pos > 0
                ? \substr($comment, 0, $pos - 1)
                : '';
        }
        return [$comment, $strTags];
    }

    /**
     * Parse phpDoc tag
     *
     * Notes:
     *    \@method tag:
     *         optional "static" keyword may precede type & name
     *             'static' returned as a boolean value
     *         parameters:  defaultValue key only returned if defined.
     *                      defaultValue is not parsed
     *
     * @param string $tagName Tag name/type
     * @param string $tagStr  Tag values (ie "[Type] [name] [<description>]")
     *
     * @return Parsed
     */
    private function parseTag($tagName, $tagStr)
    {
        $info = $this->parseTagInfo($tagName, $tagStr);
        $parser = $this->parsers->getTagParser($tagName);
        $parsed = $parser['regex']
            ? $this->parseTagRegex($parser, $tagStr)
            : \array_merge(
                \array_fill_keys($parser['parts'], null),
                \array_fill_keys(\array_intersect($parser['parts'], ['desc', 'summary']), '')
            );
        foreach ((array) $parser['callable'] as $callable) {
            $parsed = \call_user_func($callable, $parsed, $info);
        }
        if (!empty($parsed['desc'])) {
            $parsed['desc'] = $this->helper->trimDesc($parsed['desc']);
        }
        \ksort($parsed);
        return $parsed;
    }

    /**
     * Get info passed to parsers
     *
     * @param string $tagName Tag name/type
     * @param string $tagStr  Tag values (ie "[Type] [name] [<description>]")
     *
     * @return Parsed
     */
    private function parseTagInfo($tagName, $tagStr)
    {
        return array(
            'className' => $this->reflector
                ? Reflection::classname($this->reflector)
                : null,
            'elementName' => $this->reflector
                ? $this->reflector->getName()
                : null,
            'fullyQualifyType' => $this->fullyQualifyType,
            'phpDoc' => $this,
            'reflector' => $this->reflector,
            'tagName' => $tagName,
            'tagStr' => $tagStr,
        );
    }

    /**
     * Parse tag from regex
     *
     * @param array  $parser Parser info (regex & parts)
     * @param string $tagStr Raw tag body
     *
     * @return array<string,string>
     */
    private function parseTagRegex(array $parser, $tagStr)
    {
        $parsed = array();
        $matches = array();
        \preg_match($parser['regex'], $tagStr, $matches);
        foreach ($parser['parts'] as $part) {
            $default = \in_array($part, array('desc', 'summary'), true)
                ? ''
                : null;
            $parsed[$part] = isset($matches[$part]) && $matches[$part] !== ''
                ? \trim($matches[$part])
                : $default;
        }
        return $parsed;
    }

    /**
     * Parse tags
     *
     * @param string $str Portion of phpdoc content that contains tags
     *
     * @return array<string,array>
     */
    private function parseTags($str)
    {
        $regexNotTag = '(?P<value>(?:(?!^@).)*)';
        $regexTags = '#^@(?P<tag>[\w-]+)[ \t]*' . $regexNotTag . '#imsu';
        \preg_match_all($regexTags, $str, $matches, PREG_SET_ORDER);
        $singleTags = ['package', 'return'];
        $return = array();
        foreach ($matches as $match) {
            $value = $match['value'];
            $value = \preg_replace('/\n\s*\*\s*/', "\n", $value);
            $value = \trim($value);
            $value = $this->parseTag($match['tag'], $value);
            if (\in_array($match['tag'], $singleTags, true)) {
                $return[ $match['tag'] ] = $value;
                continue;
            }
            if (\in_array($match['tag'], $this->magicTags, true)) {
                $return[ $match['tag'] ][ $value['name'] ] = $value;
                continue;
            }
            $return[ $match['tag'] ][] = $value;
        }
        return $return;
    }
}
