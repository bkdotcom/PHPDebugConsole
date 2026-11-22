<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.6
 */

namespace bdk\Debug\Abstraction\Object;

use bdk\Debug\Abstraction\Abstracter;
use bdk\Debug\Abstraction\Abstraction;
use bdk\Debug\Abstraction\AbstractObject;
use bdk\Debug\Abstraction\Object\Abstraction as ObjectAbstraction;
use bdk\Debug\Abstraction\Object\Helper;
use bdk\Debug\Abstraction\Type;
use bdk\Utility\PhpDoc;
use Reflector;

/**
 * Get object magic-property info
 */
class HelperPhpDoc
{
    /** @var AbstractObject */
    private $abstractObject;

    /** @var Helper */
    protected $helper;

    /** @var PhpDoc */
    private $phpDoc;

    /** @var array<string,string> */
    private $magicPropertyTags = array(
        'property' => 'magic',
        'property-read' => 'magic-read',
        'property-write' => 'magic-write',
    );

    /**
     * Constructor
     *
     * @param AbstractObject $abstractObject Object abstracter
     */
    public function __construct(AbstractObject $abstractObject)
    {
        $this->abstractObject = $abstractObject;
        $this->helper = $abstractObject->helper;
        $this->phpDoc = $abstractObject->debug->phpDoc;
    }

    /**
     * PhpDoc @mixin tag support
     *
     * We only "inherit" public properties and methods.
     * We do not inherit magic properties or magic methods.
     * We do not follow @mixin tags
     *
     * @param ObjectAbstraction $abs Object abstraction instance
     *
     * @return void
     *
     * @link https://phpstan.org/writing-php-code/phpdocs-basics#mixins
     */
    public function addMixin(ObjectAbstraction $abs)
    {
        if (empty($abs['phpDoc']['mixin'])) {
            return;
        }
        $mixins = \array_reverse($abs['phpDoc']['mixin']);
        foreach ($mixins as $mixin) {
            $this->processMixin($abs, $mixin);
        }
    }

    /**
     * Get parsed PhpDoc
     *
     * @param Reflector $reflector        Reflector instance
     * @param bool      $fullyQualifyType Whether to further parse / resolve types
     *
     * @return array
     */
    public function getPhpDoc(Reflector $reflector, $fullyQualifyType = false)
    {
        return $this->phpDoc->getParsed($reflector, $fullyQualifyType);
    }

    /**
     * Get type and description from phpDoc comment for Constant, Case, or Property
     *
     * @param Reflector $reflector        ReflectionClassConstant, ReflectionEnumUnitCase, or ReflectionProperty
     * @param bool      $fullyQualifyType Whether to further parse / resolve types
     *
     * @return array
     */
    public function getPhpDocVar(Reflector $reflector, $fullyQualifyType = false)
    {
        /** @psalm-suppress NoInterfaceProperties */
        $name = $reflector->name;
        $phpDoc = \array_merge(array(
            'desc' => '',
            'summary' => '',
            'type' => null,
            'var' => array(),
        ), $this->getPhpDoc($reflector, $fullyQualifyType));
        $foundVar = array(
            'desc' => '',
            'type' => null,
        );
        /*
            php's getDocComment doesn't play nice with compound statements
            https://github.com/php-fig/fig-standards/blob/master/proposed/phpdoc-tags.md#518-var

            @todo check other constants/properties for matching @var tag
        */
        foreach ($phpDoc['var'] as $var) {
            if ($var['name'] === $name) {
                $foundVar = $var;
            }
        }
        unset($phpDoc['var']);
        $phpDoc['type'] = $foundVar['type'];
        if (!$phpDoc['summary']) {
            $phpDoc['summary'] = $foundVar['desc'];
        } elseif ($foundVar['desc']) {
            $phpDoc['summary'] = \trim($phpDoc['summary'] . "\n\n" . $foundVar['desc']);
        }
        return $phpDoc;
    }

    /**
     * "Magic" methods may be defined in a class' doc-block
     * If so... move this information to method info
     *
     * @param Abstraction $abs Object Abstraction instance
     *
     * @return void
     *
     * @see http://docs.phpdoc.org/references/phpdoc/tags/method.html
     */
    public function addMethods(Abstraction $abs)
    {
        $magicMethods = isset($abs['phpDoc']['method'])
            ? $abs['phpDoc']['method']
            : array();
        foreach ($magicMethods as $phpDocMethod) {
            $abs['methods'][$phpDocMethod['name']] = $this->buildMethod($phpDocMethod);
        }
        unset($abs['phpDoc']['method']);
    }

    /**
     * "Magic" properties may be defined in a class' doc-block
     * If so... move this information to the properties array
     *
     * @param ObjectAbstraction $abs Object Abstraction instance
     *
     * @return void
     *
     * @see http://docs.phpdoc.org/references/phpdoc/tags/property.html
     */
    public function addProperties(ObjectAbstraction $abs)
    {
        $properties = $abs['properties'];
        $magicTags = \array_intersect_key($abs['phpDoc'], $this->magicPropertyTags);
        foreach ($magicTags as $tagName => $tags) {
            $vis = $this->magicPropertyTags[$tagName];
            foreach ($tags as $phpDoc) {
                $name = $phpDoc['name'];
                $properties[$name] = $this->buildProp($abs, $phpDoc, $vis);
            }
            unset($abs['phpDoc'][$tagName]);
        }
        $abs['properties'] = $properties;
    }

    /**
     * Remove desc & summary if not collecting phpDoc
     *
     * Easier to collect and then remove vs having logic everywhere
     *
     * @param Abstraction $abs Object Abstraction instance
     *
     * @return void
     */
    public function clearPhpDoc(Abstraction $abs)
    {
        if ($abs['cfgFlags'] & AbstractObject::PHPDOC_COLLECT) {
            return;
        }
        $methods = $abs['methods'];
        foreach ($methods as &$methodInfo) {
            $methodInfo['phpDoc'] = array(
                'desc' => '',
                'summary' => '',
            );
            foreach (\array_keys($methodInfo['params']) as $index) {
                $methodInfo['params'][$index]['desc'] = '';
            }
            $methodInfo['return']['desc'] = '';
        }
        $abs['methods'] = $methods;
    }

    /**
     * Get defaultValue from phpDoc param
     *
     * Converts the defaultValue string to php scalar
     *
     * @param array  $param     parsed param from @method tag
     * @param string $className className where phpDoc was found
     *
     * @return mixed
     */
    public function paramValue(array $param, $className = null)
    {
        if (\array_key_exists('defaultValue', $param) === false) {
            return Abstracter::UNDEFINED;
        }
        $defaultValue = $param['defaultValue'];
        if (\in_array($defaultValue, ['true', 'false', 'null'], true)) {
            return \json_decode($defaultValue);
        }
        if (\is_numeric($defaultValue)) {
            // there are no quotes around value
            return $defaultValue * 1;
        }
        if (\preg_match('/^(array\(\s*\)|\[\s*\])$/i', $defaultValue)) {
            // empty array...
            // we're not going to eval non-empty arrays...
            //    non empty array will appear as a string
            return array();
        }
        $matches = array();
        if (\preg_match('/^(:?(?P<classname>\S+)::)?(?P<const>[^()\[\]\'"]+)$/i', $defaultValue, $matches)) {
            // appears to be a constant
            return $this->paramValueConstant($defaultValue, $className, $matches);
        }
        return \trim($defaultValue, '\'"');
    }

    /**
     * Build magic method info
     *
     * @param array $phpDoc Parsed phpdoc method info
     *
     * @return array
     */
    private function buildMethod(array $phpDoc)
    {
        $values = Methods::buildValues(\array_merge(
            $phpDoc,
            array(
                'isStatic' => $phpDoc['static'],
                'params' => $this->buildMethodParams($phpDoc, $phpDoc['declaredLast']),
                'phpDoc' => array(
                    'desc' => '',
                    'summary' => $phpDoc['desc'],
                ),
                'return' => array(
                    'desc' => '',
                    'type' => $this->helper->getType(null, $phpDoc['type']),
                ),
                'visibility' => 'magic',
            )
        ));
        \ksort($values);
        unset($values['desc'], $values['param'], $values['name'], $values['static'], $values['type']);
        return $values;
    }

    /**
     * Get parameter details for phpDoc @method param
     *
     * @param array  $parsedMethodTag Parsed @method tag
     * @param string $className       Classname where @method tag found
     *
     * @return array
     */
    private function buildMethodParams($parsedMethodTag, $className)
    {
        return \array_map(function ($phpDocParam) use ($className) {
            return MethodParams::buildValues(array(
                'defaultValue' => $this->paramValue($phpDocParam, $className),
                'isVariadic' => $phpDocParam['isVariadic'],
                'name' => $phpDocParam['name'],
                'type' => $this->helper->getType(null, $phpDocParam['type']),
            ));
        }, $parsedMethodTag['param']);
    }

    /**
     * Build property info from parsed PhpDoc magic property values
     *
     * @param ObjectAbstraction $abs    Object Abstraction instance
     * @param array             $phpDoc Parsed property docblock tag
     * @param string            $vis    Prop visibility
     *
     * @return array
     */
    private function buildProp(ObjectAbstraction $abs, $phpDoc, $vis)
    {
        $name = $phpDoc['name'];
        $existing = isset($abs['properties'][$name])
            ? $abs['properties'][$name]
            : null;
        $values = \array_merge(
            $existing ?: Properties::buildValues(),
            $phpDoc,
            array(
                'phpDoc' => array(
                    'desc' => '',
                    'summary' => $abs['cfgFlags'] & AbstractObject::PHPDOC_COLLECT
                        ? $phpDoc['desc']
                        : '',
                ),
                'type' => $this->helper->getType(null, $phpDoc['type']),
                'visibility' => $existing
                    ? \array_merge((array) $vis, (array) $existing['visibility']) // we want "magic" visibility first
                    : (array) $vis,
            )
        );
        \ksort($values);
        unset($values['desc'], $values['name']);
        return $values;
    }

    /**
     * Build default value via PhpDoc
     *
     * @param string $defaultValue Default value as specified in PhpDoc
     * @param string $className    classname where defined
     * @param array  $matches      regex matches
     *
     * @return string|Abstraction
     */
    private function paramValueConstant($defaultValue, $className, array $matches)
    {
        if ($matches['classname'] === 'self' && \defined($className . '::' . $matches['const'])) {
            return new Abstraction(Type::TYPE_IDENTIFIER, array(
                'backedValue' => \constant($className . '::' . $matches['const']),
                'typeMore' => Type::TYPE_IDENTIFIER_CONST,
                'value' => $defaultValue, // constant name
            ));
        }
        if (\defined($defaultValue)) {
            return new Abstraction(Type::TYPE_IDENTIFIER, array(
                'backedValue' => \constant($defaultValue),
                'typeMore' => Type::TYPE_IDENTIFIER_CONST,
                'value' => $defaultValue, // constant name
            ));
        }
        return $defaultValue;
    }

    /**
     * Process a mixin tag
     *
     * @param ObjectAbstraction $abs   Object abstraction instance
     * @param array             $mixin Mixin tag info
     *
     * @return void
     */
    private function processMixin(ObjectAbstraction $abs, array $mixin)
    {
        $updateInfo = static function ($info) {
            $info['declaredLast'] = null;
            $info['declaredOrig'] = null;
            $info['declaredPrev'] = null;
            $info['visibility'] = 'magic';
            return $info;
        };
        $class = $mixin['class'];
        $def = $this->abstractObject->definition->getAbstraction($class);

        $methods = \array_filter($def['methods'], static function ($info) {
            return $info['visibility'] === 'public';
        });
        $methods = \array_map($updateInfo, $methods);
        $abs['methods'] = \array_merge($methods, $abs['methods']);

        $properties = \array_filter($def['properties'], static function ($info) {
            return \in_array('public', $info['visibility'], true);
        });
        $properties = \array_map($updateInfo, $properties);
        $properties = \array_map(static function ($info) {
            $info['visibility'] = ['magic'];
            return $info;
        }, $properties);
        $abs['properties'] = \array_merge($properties, $abs['properties']);
    }
}
