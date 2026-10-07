<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2025 Brad Kent
 * @since     3.6
 */

namespace bdk\Debug\Abstraction\Object;

use bdk\Debug\Abstraction\AbstractObject;
use bdk\Debug\Abstraction\Object\Abstraction as ObjectAbstraction;
use bdk\Utility\PhpDoc;
use Reflector;

/**
 * Get object magic-property info
 */
class HelperPhpDoc
{
    /** @var AbstractObject */
    private $abstractObject;

    /** @var PhpDoc */
    private $phpDoc;

    /**
     * Constructor
     *
     * @param AbstractObject $abstractObject Object abstracter
     */
    public function __construct(AbstractObject $abstractObject)
    {
        $this->abstractObject = $abstractObject;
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
        $updateInfo = static function ($info) {
            $info['declaredLast'] = null;
            $info['declaredOrig'] = null;
            $info['declaredPrev'] = null;
            $info['visibility'] = 'magic';
            return $info;
        };
        $mixins = \array_reverse($abs['phpDoc']['mixin']);
        foreach ($mixins as $mixin) {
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
}
