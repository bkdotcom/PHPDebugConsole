<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.0.5
 */

namespace bdk\Utility;

use BackedEnum;
use InvalidArgumentException;
use OutOfBoundsException;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionConstant;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionEnumUnitCase;
use ReflectionException;
use ReflectionFunction;
use ReflectionGenerator;
use ReflectionMethod;
use ReflectionObject;
use ReflectionProperty;
use Reflector;
use UnitEnum;

/**
 * Reflection related utils
 */
class Reflection
{
    /** @var non-empty-string */
    private static $regex = '/^(?:
            (?:
                (?P<class>[\w\\\]+) # classname
                (?:::(?:
                    (?P<constant>\w+)|       # constant
                    (?:\$(?P<property>\w+))| # property
                    (?:(?P<method>\w+)\(\))| # method (note we need the parens)
                ))?
            )|(?:
                (?P<function>[\w\\\]*\w+)\(\)
            )
        )$/x';

    /**
     * Get the classname
     *
     * @param Reflector $reflector Reflector instance
     *
     * @return string|null
     *
     * @psalm-suppress MixedInferredReturnType
     * @psalm-suppress MixedMethodCall
     * @psalm-suppress MixedReturnStatement
     * @psalm-suppress UndefinedInterfaceMethod
     */
    public static function classname(Reflector $reflector)
    {
        if ($reflector instanceof ReflectionClass) {
            return $reflector->getName();
        }
        if (\method_exists($reflector, 'getDeclaringClass')) {
            return $reflector->getDeclaringClass()->getName();
        }
        return null;
    }

    /**
     * Get the fully qualified name
     *
     * @param Reflector $reflector Reflector instance
     *
     * @return string
     */
    public static function getFullyQualifiedName(Reflector $reflector)
    {
        $name = $reflector->getName();
        switch (static::getReflectorType($reflector)) {
            case 'class':
            case 'constant':
                return $name;
            case 'classConstant':
                return $reflector->getDeclaringClass()->getName() . '::' . $name;
            case 'method':
                return $reflector->getDeclaringClass()->getName() . '::' . $name . '()';
            case 'property':
                return $reflector->getDeclaringClass()->getName() . '::$' . $name;
            case 'function':
                return $name . '()'; // name includes namespace;
        }
        return '';
    }

    /**
     * Get Method's default argument list
     *
     * @param string|ReflectionMethod $method Method identifier
     *
     * @return array
     */
    public static function getMethodDefaultArgs($method)
    {
        if (\is_string($method) && \substr($method, -2) !== '()') {
            // disambiguation with constant of same name
            $method .= '()';
        }
        $refMethod = self::getReflector($method);
        if (!($refMethod instanceof ReflectionMethod)) {
            return array();
        }
        $defaultArgs = array();
        foreach ($refMethod->getParameters() as $refParameter) {
            $name = $refParameter->getName();
            $defaultArgs[$name] = $refParameter->isOptional()
                ? $refParameter->getDefaultValue()
                : null;
        }
        unset($defaultArgs['args']);
        return $defaultArgs;
    }

    /**
     * Get the "type" of reflector
     *
     * shortcut for testing instanceof
     *
     * @param Reflector|ReflectionGenerator $reflector Reflector to identify
     *
     * @return string|null class, method, property, classConstant, constant, function, generator
     */
    public static function getReflectorType($reflector)
    {
        switch (true) {
            case $reflector instanceof ReflectionClass:
                // includes ReflectionEnum & ReflectionObject
                return 'class';
            case $reflector instanceof ReflectionClassConstant:  // php 7.1
                // includes ReflectionEnumUnitCase & ReflectionEnumBackedCase
                return 'classConstant';
            case $reflector instanceof ReflectionMethod:
            case $reflector instanceof ReflectionProperty:
            case $reflector instanceof ReflectionConstant:
            case $reflector instanceof ReflectionFunction:
            case $reflector instanceof ReflectionGenerator:
                return \lcfirst(\str_replace('Reflection', '', \get_class($reflector)));
        }
        return null;
    }

    /**
     * Get Reflector for given value
     *
     * Accepts:
     *   * object
     *   * Reflector
     *   * string  class
     *   * string  class::method()
     *   * string  class::$property
     *   * string  class::CONSTANT
     *   * string  [namespace\]function()    (namespace is optional)
     *
     * @param object|string $mixed      object, or string
     * @param bool          $returnSelf (false) if passed obj is a Reflector, return it
     *
     * @return Reflector|false
     */
    public static function getReflector($mixed, $returnSelf = false)
    {
        if ($mixed instanceof Reflector && $returnSelf) {
            return $mixed;
        }
        if ($mixed instanceof BackedEnum) {
            return new ReflectionEnumBackedCase($mixed, $mixed->name);
        }
        if ($mixed instanceof UnitEnum) {
            return new ReflectionEnumUnitCase($mixed, $mixed->name);
        }
        if (\is_object($mixed)) {
            return new ReflectionObject($mixed);
        }
        return \is_string($mixed)
            ? static::getReflectorFromString($mixed)
            : false;
    }

    /**
     * Hash reflector name
     *
     * @param Reflector|string|object $reflector Reflector instance or thing to be reflected
     *
     * @return string
     *
     * @deprecated 3.6
     */
    #[\Deprecated('No replacement', '3.6')]
    public static function hash($reflector)
    {
        if (!($reflector instanceof Reflector)) {
            $reflector = self::getReflector($reflector);
        }
        return \md5(static::getFullyQualifiedName($reflector));
    }

    /**
     * Get class "id"
     *
     * Think of this like `spl_object_id()`, but for a class..  Used to validate cached class definition
     *
     * Not necessarily unique, but will change if class definition changes
     *
     * @param class-string|ReflectionClass $reflector Classname or Class reflector instance
     *
     * @return string
     */
    public static function classId($reflector)
    {
        if (\is_string($reflector)) {
            $reflector = new ReflectionClass($reflector);
        }

        $file = $reflector->getFileName();
        if ($file !== false && \is_file($file)) {
            return \hash_file('sha256', $file);
        }

        if ($reflector->isUserDefined()) {
            // must be a class created via eval().. let's return a random string
            return \bin2hex(\random_bytes(16));
        }

        $extension = $reflector->getExtension();
        $version = null;
        if ($extension !== null) {
            $version = $extension->getVersion();
        }
        $version = $version !== null && $version !== ''
            ? $version
            : PHP_VERSION;
        return \hash('sha256', $reflector->getName() . ':' . $version);
    }

    /**
     * Get inaccessible property value via reflection
     *
     * @param object|class-string $obj  Object instance or classname
     * @param string              $prop Property name
     *
     * @return mixed
     *
     * @throws InvalidArgumentException
     */
    public static function propGet($obj, $prop)
    {
        $refProp = static::getReflectionProperty($obj, $prop);
        if ($refProp->isStatic()) {
            return $refProp->getValue();
        }
        if (\is_object($obj) === false) {
            throw new InvalidArgumentException(\bdk\Utility::trans('utility.reflection.instance-prop-get', array(
                'property' => $obj . '::$' . $prop,
            )));
        }
        return PHP_VERSION_ID < 70400 || $refProp->isInitialized($obj)
            ? $refProp->getValue($obj)
            : null;
    }

    /**
     * Set inaccessible property value via reflection
     *
     * @param object|class-string $obj  object or classname
     * @param string              $prop property name
     * @param mixed               $val  new value
     *
     * @return mixed
     *
     * @throws InvalidArgumentException
     */
    public static function propSet($obj, $prop, $val)
    {
        $refProp = static::getReflectionProperty($obj, $prop);
        if ($refProp->isStatic()) {
            return $refProp->setValue(null, $val);
        }
        if (\is_object($obj) === false) {
            throw new InvalidArgumentException(\bdk\Utility::trans('utility.reflection.instance-prop-set', array(
                'property' => $obj . '::$' . $prop,
            )));
        }
        return $refProp->setValue($obj, $val);
    }

    /**
     * Get ReflectionProperty
     *
     * @param object|class-string $obj  object or classname
     * @param string              $prop property name
     *
     * @return ReflectionProperty
     * @throws OutOfBoundsException
     */
    private static function getReflectionProperty($obj, $prop)
    {
        $refProp = null;
        $ref = new ReflectionClass($obj);
        do {
            if ($ref->hasProperty($prop)) {
                $refProp = $ref->getProperty($prop);
                break;
            }
            $ref = $ref->getParentClass();
        } while ($ref);
        if ($refProp === null) {
            $className = \is_string($obj)
                ? $obj
                : \get_class($obj);
            throw new OutOfBoundsException(\bdk\Utility::trans('exception.property-undefined', array(
                'property' => $className . '::$' . $prop,
            )));
        }
        if (PHP_VERSION_ID < 80100) {
            $refProp->setAccessible(true);
        }
        return $refProp;
    }

    /**
     * String to Reflector
     *
     * Accepts:
     *   * 'class'              ReflectionClass
     *   * 'class::method()'    ReflectionMethod
     *   * 'class::$property'   ReflectionProperty
     *   * 'class::CONSTANT'    ReflectionClassConstant (if Php >= 7.1)
     *   * 'enum::CASE'         ReflectionEnumUnitCase
     *
     * @param string $string string representing class, method, property, or class constant
     *
     * @return Reflector|false
     */
    private static function getReflectorFromString($string)
    {
        $matches = [];
        \preg_match(self::$regex, $string, $matches);
        $defaults = \array_fill_keys(['class', 'constant', 'property', 'method', 'function'], null);
        $matches = \array_merge($defaults, $matches);
        // Handle enum specially due to additional checks
        try {
            return self::getReflectorFromMatches($matches);
        } catch (ReflectionException $e) {
            // do nothing
        }
        return false;
    }

    /**
     * Create a reflector based on parsed components
     *
     * @param array $matches Parsed components
     *
     * @return Reflector|false
     */
    private static function getReflectorFromMatches(array $matches)
    {
        if ($matches['class'] && PHP_VERSION_ID >= 80100 && \enum_exists($matches['class'])) {
            return self::getReflectorFromMatchesEnum($matches);
        }
        if ($matches['constant'] && PHP_VERSION_ID >= 70100) {
            $reflectionClass = new ReflectionClass($matches['class']);
            return $reflectionClass->hasConstant($matches['constant'])
                ? $reflectionClass->getReflectionConstant($matches['constant'])
                : $reflectionClass->getMethod($matches['constant']);
        }
        switch (true) {
            case $matches['method']:
                return new ReflectionMethod($matches['class'], $matches['method']);
            case $matches['property']:
                return new ReflectionProperty($matches['class'], $matches['property']);
            case $matches['class']:
                return new ReflectionClass($matches['class']);
            case $matches['function']:
                return new ReflectionFunction($matches['function']);
        }
        return false;
    }

    /**
     * Get enum reflector from string matches
     *
     * @param array $matches regex matches
     *
     * @return Reflector ReflectionEnum | ReflectionEnumUnitCase | ReflectionEnumBackedCase | ReflectionClassConstant
     */
    private static function getReflectorFromMatchesEnum(array $matches)
    {
        $refEnum = new ReflectionEnum($matches['class']);
        if (empty($matches['constant'])) {
            return $refEnum;
        }
        return $refEnum->hasCase($matches['constant'])
            ? $refEnum->getCase($matches['constant']) // ReflectionEnumUnitCase or ReflectionEnumBackedCase
            : $refEnum->getReflectionConstant($matches['constant']);  // ReflectionClassConstant
    }
}
