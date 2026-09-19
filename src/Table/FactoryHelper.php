<?php

namespace bdk\Table;

use bdk\Debug\Utility\PhpType;
use bdk\Table\Factory;
use Exception;
use Throwable;

/**
 * Helper for Factory
 */
class FactoryHelper
{
    /** @var array reference to Factory options */
    private $options;

    /** @var array reference to Factory meta */
    private $meta;

    private $valInfoDefaults = array(
        'className' => null,
        'objectAsScalar' => false,  // whether to treat object as a single value vs iterating
        'toString' => true, // true:  collect toString value (if object has __toString method)
                            // string:  use this value as toString value
        'type' => null,
    );

    /**
     * Constructor
     *
     * @param array $options Options
     * @param array $meta    Table meta info
     */
    public function __construct(array &$options, array &$meta)
    {
        $this->options = &$options;
        $this->meta = &$meta;
    }

    /**
     * Get value type
     *
     * @param mixed $value Value to get type of
     * @param bool  $isRow Does value represent a row?
     *
     * @return array
     */
    public function getValInfo($value, $isRow = false)
    {
        if (\is_callable($this->options['getValInfo'])) {
            return \call_user_func($this->options['getValInfo'], $value, $isRow);
        }
        $isObject = false;
        $type = PhpType::getDebugType($value, $isRow ? 0 : PhpType::ENUM_AS_OBJECT, $isObject);
        return array(
            'className' => $isObject ? $type : null,
            'objectAsScalar' => false,
            'toString' => true,
            'type' => $isObject
                ? 'object'
                : $type,
        );
    }

    /**
     * Get object values as key->value array
     *
     * @param object $obj     Object
     * @param array  $valInfo Value info for object
     *
     * @return array
     */
    public function getObjectValues(object $obj, array $valInfo = array())
    {
        $valInfo = \array_merge($this->valInfoDefaults, $valInfo);
        $vals = array();
        $toString = null;
        if (\is_string($valInfo['toString'])) {
            $toString = $valInfo['toString'];
        } elseif (\method_exists($obj, '__toString') && $valInfo['toString']) {
            $toString = (string) $obj;
        }
        if ($toString !== null) {
            $vals[Factory::KEY_SCALAR] = $toString;
        }
        foreach ($obj as $k => $v) {
            $vals[$k] = $v;
        }
        return $vals;
    }

    /**
     * Get row values (row cell values)
     *
     * @param mixed      $row Row (object, array, or scalar value)
     * @param int|string $key Row's index/key
     *
     * @return array key->value array
     */
    public function getRowValues($row, $key)
    {
        $valInfo = $this->getValInfo($row, true);
        if ($valInfo['type'] === 'array') {
            $this->meta['rowTypes']['array']++;
            return $this->getRowValuesArray($row, $key);
        }
        if ($valInfo['type'] === 'object' && $valInfo['objectAsScalar'] === false) {
            return $this->getRowValuesObject($row, $key, $valInfo);
        }
        $this->meta['rowTypes']['scalar']++;
        return $this->getRowValuesScalar($row, $key, $valInfo);
    }

    /**
     * Get object values as key->value array while specifying keys
     *
     * @param object $obj     Object
     * @param array  $valInfo Value info for object
     * @param array  $keys    Keys to retrieve
     *
     * @return array
     */
    private function getObjectValuesKeys(object $obj, array $valInfo, array $keys)
    {
        $valsAll = $this->getObjectValues($obj, $valInfo);
        // @phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
        \set_error_handler(static function ($type, $message) {
            throw new Exception($message);
        });
        $vals = array();
        foreach ($keys as $key) {
            try {
                $vals[$key] = \array_key_exists($key, $valsAll)
                    ? $valsAll[$key]
                    : $obj->{$key};
            } catch (Exception $e) {
                $vals[$key] = Factory::VAL_UNDEFINED;
            } catch (Throwable $e) {
                $vals[$key] = Factory::VAL_UNDEFINED;
            }
        }
        \restore_error_handler();
        return $vals;
    }

    /**
     * "Convert" array to key=>values for TableRow
     *
     * @param array     $row array being passed to construct a table row
     * @param array-key $key key for table row
     *
     * @return array
     */
    private function getRowValuesArray($row, $key)
    {
        return \array_replace(array(
            Factory::KEY_INDEX => $key,
        ), $row);
    }

    /**
     * Convert object to key=>values for TableRow
     *
     * @param object    $row     object being passed to construct a table row
     * @param array-key $key     key for table row
     * @param array     $valInfo value info for row
     *
     * @return array
     */
    private function getRowValuesObject(object $row, $key, array $valInfo)
    {
        $values = $this->options['columns']
            ? $this->getObjectValuesKeys($row, $valInfo, $this->options['columns'])
            : $this->getObjectValues($row, $valInfo);
        isset($values[Factory::KEY_SCALAR])
            ? $this->meta['rowTypes']['objectWithScalar']++
            : $this->meta['rowTypes']['object']++;
        // @phpcs:ignore SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys
        return \array_replace(array(
            Factory::KEY_INDEX => $key,
            Factory::KEY_CLASS_NAME => $valInfo['className'],
        ), $values);
    }

    /**
     * "Convert" a "scalar key=>values for TableRow
     *
     * @param array     $row     value being passed to construct a table row
     * @param array-key $key     key for table row
     * @param array     $valInfo value info for row
     *
     * @return array
     */
    private function getRowValuesScalar($row, $key, array $valInfo)
    {
        // @phpcs:ignore SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys
        return array(
            Factory::KEY_INDEX => $key,
            Factory::KEY_CLASS_NAME => $valInfo['type'] === 'object'
                ? $valInfo['className']
                : Factory::VAL_UNDEFINED,
            Factory::KEY_SCALAR => $row,
        );
    }
}
