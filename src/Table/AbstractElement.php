<?php

namespace bdk\Table;

use bdk\Debug\Utility\ArrayUtil;
use JsonSerializable;
use Serializable;

/**
 * Handle json & serialization
 */
abstract class AbstractElement implements JsonSerializable, Serializable
{
    /** @var array<string,mixed> */
    protected $attribs = array();

    /** @var list<Element> */
    protected $children = array();

    /** @var array<string,mixed> */
    protected $defaults = array(
        'tagName' => 'div',
    );

    /** @var string|null */
    protected $html = null;

    /** @var string */
    protected $tagName = 'div';

    /**
     * Serialize magic method
     * (since php 7.4)
     *
     * @return array<string,mixed>
     */
    public function __serialize()
    {
        $data = array(
            'attribs' => $this->attribs,
            'children' => \array_map(static function ($child) {
                $data = $child->__serialize();
                if (\count($data) === 1) {
                    return \reset($data);
                }
                return $data;
            }, $this->children),
            'html' => $this->html,
            'meta' => $this->getMeta(),
            'tagName' => $this->tagName,
        );
        $data = \array_filter($data, static function ($val) {
            return $val !== null && $val !== [];
        });
        return ArrayUtil::diffDeep($data, $this->defaults);
    }

    /**
     * Unserialize
     *
     * @param array $data serialized data
     *
     * @return void
     */
    public function __unserialize(array $data)
    {
        $this->setProperties($data);
    }

    /**
     * Get meta value(s)
     *
     * @param string $key     key to get
     *                        if not passed, return all meta values
     * @param mixed  $default (null) value to get
     *
     * @return mixed
     */
    abstract public function getMeta($key = null, $default = null);

    /**
     * Implements `JsonSerializable`
     *
     * @return array<string,mixed>
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        $data = $this->__serialize();
        if (\array_keys($data) === ['children']) {
            return $data['children'];
        }
        if (\array_keys($data) === ['html']) {
            return $data['html'];
        }
        return $data;
    }

    /**
     * Implements `Serializable`
     *
     * @return string
     */
    public function serialize()
    {
        return \serialize($this->__serialize());
    }

    /**
     * Implements `Serializable`
     *
     * @param string $data serialized data
     *
     * @return void
     */
    public function unserialize($data)
    {
        /** @var mixed */
        $unserialized = \unserialize($data);
        if (\is_array($unserialized)) {
            $this->__unserialize($unserialized);
        }
    }

    /**
     * Set multiple properties via setter methods
     *
     * @param array<string,mixed> $props Properties
     *
     * @return void
     */
    protected function setProperties(array $props)
    {
        foreach ($props as $name => $val) {
            $method = 'set' . \ucfirst($name);
            if (\method_exists($this, $method)) {
                $this->$method($val);
            }
        }
    }
}
