<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.6
 */

namespace bdk\Debug\Serialize;

use bdk\Debug;
use bdk\Debug\Abstraction\Abstraction;
use bdk\Debug\Abstraction\AbstractObject;
use bdk\Debug\Abstraction\Object\Abstraction as ObjectAbstraction;
use bdk\Debug\Abstraction\Object\Definition;
use bdk\Debug\Abstraction\Object\MethodParams;
use bdk\Debug\Abstraction\Object\Methods;
use bdk\Debug\Abstraction\Object\Properties;
use bdk\Debug\Serialize\UnserializeLogBackwards;
use bdk\PubSub\ValueStore;
use bdk\Utility\ArrayUtil;

/**
 * "Normalize" log entries and values
 */
class UnserializeLogBackwardsObject
{
    /** @var Debug */
    protected static $debug;

    /**
     * Update class definition
     *
     * @param ValueStore $def   Class definition to update
     * @param Debug      $debug Debug instance
     *
     * @return ValueStore
     */
    public static function updateClassDefinition(ValueStore $def, Debug $debug)
    {
        self::$debug = $debug;
        $values = self::updateClassDefinitionValues($def);
        if ($values['className'] !== "\x00default\x00") {
            $valueStoreDefault = self::$debug->abstracter->abstractObject->definition->getValueStoreDefault();
            $def = new ObjectAbstraction($valueStoreDefault, $values);
            self::$debug->abstracter->abstractObject->definition->markAsUsed($valueStoreDefault);
            return $def;
        }
        return $def->setValues($values);
    }

    /**
     * Update object abstraction
     *
     * @param Abstraction $abs   Object Abstraction
     * @param Debug       $debug Debug instance
     *
     * @return AbstractObject
     */
    public static function updateObjectAbstraction(Abstraction $abs, Debug $debug)
    {
        self::$debug = $debug;
        $values = $abs->getValues();
        $values = self::updateObjectAbstractionValues($values);

        $classDefinition = self::$debug->data->get('classDefinitions.' . $values['className']);
        if ($classDefinition === null) {
            $valuesDef = \array_diff_key($values, \array_flip(['debugMethod']));
            $classDefinition = new ValueStore($valuesDef);
            $classDefinition = self::updateClassDefinition($classDefinition, self::$debug);
            self::$debug->data->set('classDefinitions.' . $values['className'], $classDefinition);
        }
        $values = ArrayUtil::diffDeep($values, $classDefinition->getValues());
        return new ObjectAbstraction($classDefinition, $values);
    }

    /**
     * Get updated class definition values
     *
     * @param ValueStore $def Class definition
     *
     * @return array
     */
    private static function updateClassDefinitionValues(ValueStore $def)
    {
        $values = $def->getValues();
        $values = \array_filter($values, static function ($val) {
            return $val !== null;
        });
        if ($values['className'] === "\x00default\x00") {
            $values['cfgFlags'] = self::$debug->abstracter->abstractObject->definition->getValueStoreDefault()->getValue('cfgFlags');
            $values['scopeClass'] = null;
        }
        $values['__isUsed'] = true;
        $values = self::updateCommonValues($values, true);
        if (
            isset($values['scopeClass'])
            && \in_array($values['scopeClass'], [
                '',
                'bdk\\Debug',
                'bdk\\Debug\\Abstraction\\AbstractObject',
            ], true)
        ) {
            $values['scopeClass'] = null;
        }
        return AbstractObject::buildValues(Definition::buildValues($values));
    }

    /**
     * Update Definition or instance values
     *
     * @param array $values       Abstraction values
     * @param bool  $isDefinition Whether we're updating definition or instance
     *
     * @return array
     */
    private static function updateCommonValues(array $values, $isDefinition = false)
    {
        $values['definition'] = self::updateDefinition($values['definition']);
        $values['methods'] = self::updateObjectMethods($values['methods'], $isDefinition);
        $values['phpDoc'] = self::updatePhpDoc($values['phpDoc']);
        $values['properties'] = self::updateObjectProperties($values['properties'], $isDefinition);
        unset($values['debugMethod']);
        unset($values['traverseValues']);
        return $values;
    }

    /**
     * Update class definition values (extensionName, fileName, startLine)
     *
     * @param array $values Key/Value pairs
     *
     * @return array
     */
    private static function updateDefinition(array $values)
    {
        $values = \array_merge(array(
            'id' => null,
        ), $values);
        \ksort($values);
        foreach ($values as $k => $v) {
            if ($v === false) {
                $values[$k] = null;
            }
        }
        return $values;
    }

    /**
     * Update object abstraction values
     *
     * @param array $values Values to update
     *
     * @return array
     */
    private static function updateObjectAbstractionValues(array $values)
    {
        if (isset($values['collectMethods'])) {
            if ($values['collectMethods'] === false) {
                $values['cfgFlags'] &= ~AbstractObject::METHOD_COLLECT;
            }
            unset($values['collectMethods']);
        }

        $values = \array_filter($values, static function ($val) {
            return $val !== null;
        });

        if (isset($values['scopeClass']) && \in_array($values['scopeClass'], ['', 'bdk\\Debug\\Abstraction\\AbstractObject'], true)) {
            // prior to 3.4 scopeClass settled on AbstractObject
            $values['scopeClass'] = null;
        }

        $values = self::updateCommonValues($values);

        // $values['definition'] = self::updateDefinition($values['definition']);
        // $values['methods'] = self::updateObjectMethods($values['methods']);
        // $values['phpDoc'] = self::updatePhpDoc($values['phpDoc']);
        // $values['properties'] = self::updateObjectProperties($values['properties']);

        $values = AbstractObject::buildValues($values);

        // unset($values['debugMethod']);
        unset($values['sort']);
        // unset($values['traverseValues']);

        return $values;
    }

    /**
     * Convert old object inheritance keys to current names
     *
     * @param array $values Object abstraction values
     *
     * @return array
     */
    private static function updateObjectInheritance(array $values)
    {
        if (\array_key_exists('inheritedFrom', $values)) {
            $values['declaredLast'] = $values['inheritedFrom'];
            unset($values['inheritedFrom']);
        }
        if (\array_key_exists('overrides', $values)) {
            $values['declaredPrev'] = $values['overrides'];
            unset($values['overrides']);
        }
        if (\array_key_exists('originallyDeclared', $values)) {
            $values['declaredOrig'] = $values['originallyDeclared'];
            unset($values['originallyDeclared']);
        }
        return $values;
    }

    /**
     * Update object method info
     *
     * @param array $methods      Abstracted methods
     * @param bool  $isDefinition Whether the method info is for a class definition (vs method info on an object instance)
     *
     * @return array
     */
    private static function updateObjectMethods(array $methods, $isDefinition = false)
    {
        return ArrayUtil::mapWithKeys(static function (array $info, $methodName) use ($isDefinition) {
            return self::updateObjectMethod($info, $methodName, $isDefinition);
        }, $methods);
    }

    /**
     * Update method info
     *
     * @param array  $info         Method info
     * @param string $methodName   Method name
     * @param bool   $isDefinition Whether the method info is for a class definition (vs method info on an object instance)
     *
     * @return array
     */
    private static function updateObjectMethod(array $info, $methodName, $isDefinition = false)
    {
        $info = self::updateObjectInheritance($info);
        $info = Methods::buildValues($info);

        $info['return']['type'] = self::updateMethodReturnType($methodName, $info['return']['type']);

        if ($methodName === '__toString') {
            $info['implements'] = 'Stringable';
        }
        $info['params'] = \array_map([__CLASS__, 'updateObjectMethodParam'], \array_values($info['params']));
        $info['phpDoc'] = self::updatePhpDoc($info['phpDoc']);
        if (isset($info['phpDoc']['return'])) {
            $info['return']['desc'] = $info['phpDoc']['return']['desc'];
            $info['return']['type']['phpDoc'] = $info['phpDoc']['return']['type'];
            unset($info['phpDoc']['return']);
        }
        if (isset($info['return']['desc']) === false) {
            $info['return']['desc'] = '';
        }
        if ($isDefinition && isset($info['returnValue'])) {
            $info['returnValue'] = null;
        }
        \ksort($info['return']);
        return $info;
    }

    /**
     * Update method return type
     *
     * @param string $methodName Method name
     * @param mixed  $type       Type info
     *
     * @return array
     */
    private static function updateMethodReturnType($methodName, $type)
    {
        if ($methodName === '__toString') {
            return array(
                'allowsNull' => false,
                'php' => 'string',
                'phpDoc' => null,
            );
        }
        if (\is_array($type)) {
            return $type;
        }
        return array(
            'allowsNull' => null,
            'php' => null,
            'phpDoc' => $type,
        );
    }

    /**
     * Update method param
     *
     * @param array $paramInfo Method parameter info
     *
     * @return array
     */
    private static function updateObjectMethodParam(array $paramInfo)
    {
        $paramInfo = MethodParams::buildValues($paramInfo);
        $paramInfo['name'] = \trim($paramInfo['name'], '&$.');
        unset($paramInfo['constantName']); // v2.3
        if (\is_array($paramInfo['type']) === false) {
            $paramInfo['type'] = array(
                'allowsNull' => false,
                'php' => null,
                'phpDoc' => $paramInfo['type'],
            );
        }
        return $paramInfo;
    }

    /**
     * Update object property info
     *
     * @param array $properties   Abstracted properties
     * @param bool  $isDefinition Whether the property info is for a class definition (vs property info on an object instance)
     *
     * @return array
     */
    private static function updateObjectProperties(array $properties, $isDefinition = false)
    {
        return \array_map(static function (array $info) use ($isDefinition) {
            $info = UnserializeLogBackwards::updateValues($info);
            $info = self::updateObjectInheritance($info);
            $info = Properties::buildValues($info);
            $info['visibility'] = (array) $info['visibility'];
            if (isset($info['desc'])) {
                $info['phpDoc']['desc'] = $info['desc'];
            }
            if (\is_array($info['type']) === false) {
                $info['type'] = array(
                    'allowsNull' => true,
                    'php' => null,
                    'phpDoc' => $info['type'],
                );
            }
            if ($isDefinition) {
                unset($info['scopeClass']);
            }
            $info = \array_diff_assoc($info, array(
                'isExcluded' => false,
            ));
            unset($info['desc']);
            return $info;
        }, $properties);
    }

    /**
     * Update phpDoc values
     * prior to 3.3 null was used vs ''
     *
     * @param array $phpDoc phpDoc values
     *
     * @return array
     */
    private static function updatePhpDoc(array $phpDoc)
    {
        if (isset($phpDoc['description'])) {
            $phpDoc['desc'] = $phpDoc['description'];
            $phpDoc['description'] = null;
        }
        $phpDoc = \array_filter($phpDoc, static function ($val) {
            return $val !== null;
        });
        $phpDoc = \array_merge(array(
            'desc' => '',
            'summary' => '',
        ), $phpDoc);
        return $phpDoc;
    }
}
