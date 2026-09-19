<?php

namespace bdk\Table;

use bdk\Debug\Utility\ArrayUtil;
use bdk\Debug\Utility\Html;
use InvalidArgumentException;

/**
 * Base class for table elements (Table, TableRow, TableCell)
 */
class Element extends AbstractElement
{
    /** @var bool */
    protected $buildingHtml = false;

    /** @var array>string,mixed> */
    protected $cfg = array(
        'indent' => false,
    );

    /** @var array<string,mixed> */
    protected $meta = array();

    /** @var Element|null */
    protected $parent = null;

    /**
     * Constructor
     *
     * @param string               $tagName        Element's tagName (ie 'div', 'span', 'td', etc)
     * @param list<Element>|string $childrenOrHtml Child elements or HTML content
     */
    public function __construct($tagName, $childrenOrHtml = '')
    {
        $this->setTagName($tagName);
        if (ArrayUtil::isList($childrenOrHtml)) {
            $this->setChildren($childrenOrHtml);
            return;
        }
        if (\is_array($childrenOrHtml)) {
            // associative array of properties
            $this->setProperties($childrenOrHtml);
            return;
        }
        $this->setHtml($childrenOrHtml);
    }

    /**
     * Get html attributes
     *
     * @return array
     */
    public function getAttribs()
    {
        $defaultAttribs = isset($this->defaults['attribs'])
            ? $this->defaults['attribs']
            : array();
        $attribs = ArrayUtil::mergeDeep($defaultAttribs, $this->attribs);
        \ksort($attribs);
        return $attribs;
    }

    /**
     * Get child elements
     *
     * @return array<Element>
     */
    public function getChildren()
    {
        return $this->children;
    }

    /**
     * Get "inner" html content
     *
     * @return string|null
     */
    public function getHtml()
    {
        $children = $this->getChildren();
        if ($children) {
            $innerHtml = "\n" . \implode('', \array_map(static function ($child) {
                return $child->getOuterHtml() . "\n";
            }, $children));
            if ($this->cfg['indent']) {
                $innerHtml = \str_replace("\n", "\n  ", $innerHtml);
                return \substr($innerHtml, 0, -2);
            }
            return $innerHtml;
        }
        return $this->html;
    }

    /**
     * Get the index of this element amongst it's siblings
     *
     * @return int|null
     */
    public function getIndex()
    {
        if ($this->parent === null) {
            return null;
        }
        $siblings = $this->parent->getChildren();
        return \array_search($this, $siblings, true);
    }

    /**
     * {@inheritDoc}
     */
    public function getMeta($key = null, $default = null)
    {
        if ($key === null) {
            \ksort($this->meta);
            return $this->meta;
        }
        return \array_key_exists($key, $this->meta)
            ? $this->meta[$key]
            : $default;
    }

    /**
     * Return element as html
     *
     * @return string
     */
    public function getOuterHtml()
    {
        // get innerHTML first... may update attribs
        $innerHtml = $this->getHtml();
        return Html::buildTag($this->getTagName(), $this->getAttribs(), $innerHtml);
    }

    /**
     * Get parent element
     *
     * @return Element|null;
     */
    public function getParent()
    {
        return $this->parent;
    }

    /**
     * Get element's tag name (ie 'span', 'div', 'td', etc)
     *
     * @return string
     */
    public function getTagName()
    {
        return $this->tagName;
    }

    /**
     * Get element's text content
     *
     * @return string
     */
    public function getText()
    {
        $children = $this->getChildren();
        if ($children) {
            return \implode('', \array_map(static function (self $child) {
                return $child->getText();
            }, $children));
        }
        return \htmlspecialchars_decode(\strip_tags($this->html));
    }

    /**
     * Add class(es) to element
     *
     * @param string|array $class Class(es) to add
     *
     * @return $this
     */
    public function addClass($class)
    {
        list($newClasses, $classesBefore) = $this->normalizeClass($class);
        $classesAfter = $this->mergeClasses($classesBefore, $newClasses);
        return $this->setAttrib('class', $classesAfter);
    }

    /**
     * Append child element
     *
     * @param self $child Child element
     *
     * @return $this
     */
    public function appendChild(self $child)
    {
        $child->setParent($this);
        $this->children[] = $child;
        return $this;
    }

    /**
     * Remove class(es) from element
     *
     * @param string|list<string> $class Class(es) to remove
     *
     * @return $this
     */
    public function removeClass($class)
    {
        list($classesRemove, $classesBefore) = $this->normalizeClass($class, true);
        $classesAfter = \array_diff($classesBefore, $classesRemove);
        return $this->setAttrib('class', $classesAfter);
    }

    /**
     * Update attribute value
     *
     * @param string $name  Name
     * @param mixed  $value Value
     *
     * @return $this
     */
    public function setAttrib($name, $value)
    {
        if ($name === 'class') {
            $value = $this->normalizeClass($value, true)[0];
        }
        $attribs = &$this->attribs;
        if ($this->buildingHtml) {
            $this->defaults = \array_merge(array(
                'attribs' => array(),
            ), $this->defaults);
            $attribs = &$this->defaults['attribs'];
        }
        $attribs[$name] = $value;
        if ($name === 'class' && empty($value)) {
            unset($attribs[$name]);
        }
        return $this;
    }

    /**
     * Set html attribute(s)
     *
     * @param array $attribs Attributes
     *
     * @return $this
     */
    public function setAttribs(array $attribs)
    {
        \array_walk($attribs, function ($value, $key) {
            $this->setAttrib($key, $value);
        });
        return $this;
    }

    /**
     * Set children elements
     *
     * @param array $children Child elements
     *
     * @return $this
     *
     * @throws InvalidArgumentException
     */
    public function setChildren(array $children)
    {
        $this->children = [];
        foreach ($children as $child) {
            $this->appendChild($child);
        }
        return $this;
    }

    /**
     * Set default values
     *
     * Default values will not be included when serializing
     *
     * @param array $defaults Default values
     *
     * @return $this
     */
    public function setDefaults($defaults)
    {
        $this->defaults = $defaults;
        return $this;
    }

    /**
     * Set html content
     *
     * @param string $html Html content
     *
     * @return $this
     */
    public function setHtml($html)
    {
        $this->html = $html;
        return $this;
    }

    /**
     * Set meta value(s)
     *
     * Value(s) get merged with existing values
     *
     * @param mixed $mixed (string) key or (array) key/value array
     * @param mixed $val   value if updating a single key
     *
     * @return $this
     */
    public function setMeta($mixed, $val = null)
    {
        if (\is_array($mixed) === false) {
            $mixed = array($mixed => $val);
        }
        $this->meta = \array_merge($this->meta, $mixed);
        return $this;
    }

    /**
     * Set parent element
     *
     * @param Element|null $parent Parent element
     *
     * @return $this
     *
     * @throws InvalidArgumentException
     */
    public function setParent($parent)
    {
        if ($parent !== null && ($parent instanceof Element) === false) {
            throw new InvalidArgumentException('Parent must be instance of ' . __CLASS__ . ' (or null)');
        }
        $this->parent = $parent;
        return $this;
    }

    /**
     * Set the tagName of the element (ie 'div', 'span', 'td', etc)
     *
     * @param string $tagName Element's tagName
     *
     * @return $this
     */
    public function setTagName($tagName)
    {
        $this->tagName = \strtolower($tagName);
        return $this;
    }

    /**
     * Set text content
     *
     * @param string $text Text content
     *
     * @return $this
     */
    public function setText($text)
    {
        $this->html = \htmlspecialchars($text);
        return $this;
    }

    /**
     * Add/remove class values
     *
     * @param array $existing start values
     * @param array $new      new values
     *
     * @return list<string>
     */
    private function mergeClasses(array $existing, array $new)
    {
        $after = $existing;
        foreach ($new as $key => $val) {
            if (\is_int($key)) {
                $after[] = $val;
                continue;
            }
            // add/remove based on boolean value
            if (\filter_var($val, FILTER_VALIDATE_BOOLEAN) === false) {
                $after = \array_diff($after, [$key]);
                continue;
            }
            $after[] = $key;
        }
        $after = \array_values(\array_filter(\array_unique($after)));
        \sort($after);
        return $after;
    }

    /**
     * Normalize class value
     *
     * class may be a
     *  - class string (space-separated)
     *  - list of class strings
     *  - associative array of class => boolean (true=add, false=remove)
     *
     * @param string|array $class  Class(es)
     * @param bool         $asList Whether to return passed classes as list
     *
     * @return array new classes and current classes
     */
    private function normalizeClass($class, $asList = false)
    {
        $classesCurrent = [];
        if ($this->buildingHtml) {
            $classesCurrent = isset($this->defaults['attribs']['class'])
                ? $this->defaults['attribs']['class']
                : [];
        } elseif (isset($this->attribs['class'])) {
            $classesCurrent = $this->attribs['class'];
        }
        $classesArray = \is_string($class)
            ? \explode(' ', $class)
            : $class;
        return [
            $asList
                ? $this->mergeClasses([], $classesArray)
                : $classesArray,
            $classesCurrent,
        ];
    }
}
