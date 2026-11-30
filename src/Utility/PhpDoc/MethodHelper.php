<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.6
 */

namespace bdk\Utility\PhpDoc;

use bdk\Utility;
use bdk\Utility\PhpDoc;
use bdk\Utility\PhpDoc\Helper;
use ReflectionMethod;

/**
 * Parse 'method' tag (magic methods)
 *
 * @psalm-import-type TagInfo from \bdk\Utility\PhpDoc
 */
class MethodHelper
{
    /** @var Helper */
    protected $helper;

    /** @var PhpDoc */
    private $phpDoc;

    /**
     * Constructor
     *
     * @param PhpDoc $phpDoc PhpDoc instance
     * @param Helper $helper PhpDoc helper instance
     */
    public function __construct(PhpDoc $phpDoc, Helper $helper)
    {
        $this->phpDoc = $phpDoc;
        $this->helper = $helper;
    }

    /**
     * Process parsed method phpDoc
     *
     * @param ReflectionMethod $reflector        ReflectionMethod instance
     * @param array            $phpDoc           Parsed phpDoc
     * @param bool             $fullyQualifyType Whether to fully qualify type(s)
     *
     * @return array
     */
    public function postParse(ReflectionMethod $reflector, array $phpDoc, $fullyQualifyType)
    {
        $phpDoc['param'] = $this->keyAndNameParams($reflector, $phpDoc['param']);
        if (PHP_VERSION_ID >= 80600) {
            $phpDoc['param'] = $this->mergeParamComments($reflector, $phpDoc['param'], $fullyQualifyType);
        }
        return $phpDoc;
    }

    /**
     * Process parsed method phpDoc
     *
     * @param array $phpDoc Parsed phpDoc
     *
     * @return array
     */
    public function postParseWithoutReflector(array $phpDoc)
    {
        $paramsNew = array();
        foreach ($phpDoc['param'] as $param) {
            if (isset($param['name'])) {
                $paramsNew[$param['name']] = $param;
                continue;
            }
            $paramsNew[] = $param;
        }
        $phpDoc['param'] = $paramsNew;
        return $phpDoc;
    }

    /**
     * Handle method inheritance
     *
     *  + Constructors may have different signatures - don't inherit parameter info if signature doesn't match
     *  + parameter names may have changed - handle them as the same param
     *
     * @param ReflectionMethod $parentRef    Parent method reflector
     * @param ReflectionMethod $childRef     Child method reflector
     * @param array            $phpDocParent Parsed parent phpDoc
     * @param array            $phpDocChild  Parsed child phpDoc
     *
     * @return array
     */
    public function inheritMethod(ReflectionMethod $parentRef, ReflectionMethod $childRef, array $phpDocParent, array $phpDocChild)
    {
        if ($childRef->getName() === '__construct') {
            $length = $this->inheritMethodConstruct($parentRef, $childRef);
            $phpDocParent['param'] = \array_slice($phpDocParent['param'], 0, $length);
        }

        $parentParamNames = \array_map(static function ($paramRef) {
            return $paramRef->getName();
        }, $parentRef->getParameters());
        // \bdk\Debug::log('parentParamNames', $parentRef->getDeclaringClass()->getName() . '::' . $parentRef->getName(), $parentParamNames);
        $parentParamTemp = array();
        foreach ($childRef->getParameters() as $i => $childParamRef) {
            $childName = $childParamRef->getName();
            if (!isset($parentParamNames[$i])) {
                // we must be iterating __constructor params
                // \bdk\Debug::varDump('parentParamNames', $childName, $childRef->getDeclaringClass()->getName(), $parentRef->getDeclaringClass()->getName() . '::' . $parentRef->getName(), $parentParamNames);
                break;
            }
            $parentName = $parentParamNames[$i];
            if ($parentName !== $childName && isset($phpDocParent['param'][$parentName])) {
                // \bdk\Debug::log('rename', $parentName, $childName);
                $parentParamTemp[$childName] = $phpDocParent['param'][$parentName];
                $parentParamTemp[$childName]['name'] = $childName;
                unset($phpDocParent['param'][$parentName]);
            }
        }
        // add the renamed params back
        $phpDocParent['param'] = \array_merge($phpDocParent['param'], $parentParamTemp);

        $phpDocChild['param'] = \array_replace_recursive($phpDocParent['param'], $phpDocChild['param']);
        return $phpDocChild;
    }

    /**
     * Merge any parameter level phpDocs (php 8.6) into parsed method phpDoc
     *
     * @param ReflectionMethod $reflector        Reflector instance
     * @param array            $params           Parsed method param tags
     * @param int              $fullyQualifyType Whether to fully qualify type(s)
     *
     * @return array
     */
    public function mergeParamComments(ReflectionMethod $reflector, array $params, $fullyQualifyType)
    {
        $refParams = $reflector->getParameters();
        $paramDocs = array();
        foreach ($refParams as $refParam) {
            $name = $refParam->getName();
            $isComplete = isset($this->parsedWorking['param'][$name]) && !empty($this->parsedWorking['param'][$name]['desc']) && !empty($this->parsedWorking['param'][$name]['type']);
            if ($isComplete) {
                continue;
            }
            $parsedParam = $this->phpDoc->getParsed($refParam, $fullyQualifyType, false, false);
            if ($this->helper->isNotEmpty($parsedParam)) {
                $parsedParam = \array_merge(array(
                    'desc' => $parsedParam['summary'],
                    'name' => $name,
                ), \array_shift($parsedParam['param']));
                $paramDocs[$name] = \array_filter($parsedParam, [$this->helper, 'isNotEmpty']);
            }
        }
        return \array_replace_recursive($params, $paramDocs);
    }

    /**
     * Php allows constructors to have different signature.
     * We only want to inherit php doc for matching params
     *
     * @param ReflectionMethod $parentMethod Parent method reflector
     * @param ReflectionMethod $childMethod  Child method reflector
     *
     * @return int
     */
    private function inheritMethodConstruct(ReflectionMethod $parentMethod, ReflectionMethod $childMethod)
    {
        $parentParams = $parentMethod->getParameters();
        $childParams = $childMethod->getParameters();
        foreach ($parentParams as $i => $parentParam) {
            if (isset($childParams[$i]) === false) {
                return $i;
            }
            $childParam = $childParams[$i];
            if ($parentParam->getName() !== $childParam->getName()) {
                return $i;
            }
            $sameType = Utility::callSuppressed(static function () use ($parentParam, $childParam) {
                return (string) $parentParam->getType() === (string) $childParam->getType();
            });
            if (!$sameType) {
                return $i;
            }
        }
        return \count($parentParams);
    }

    /**
     * Rekey params based on name
     *
     * @param ReflectionMethod $reflector ReflectionMethod instance
     * @param array            $params    Parsed params
     *
     * @return array
     */
    private function keyAndNameParams(ReflectionMethod $reflector, array $params)
    {
        $resolved = [];
        $unnamed = [];
        $signatureNames = \array_map(static function ($paramRef) {
            return $paramRef->getName();
        }, $reflector->getParameters());

        // Pass 1: Bind all explicitly named @param tags
        foreach ($params as $param) {
            if ($param['name'] !== null) {
                $resolved[$param['name']] = $param;
                continue;
            }
            $unnamed[] = $param;
        }

        // Pass 2: Map unnamed params to undocumented parameters in signature order
        foreach ($signatureNames as $name) {
            if (isset($resolved[$name]) === false && !empty($unnamed)) {
                $resolved[$name] = \array_shift($unnamed);
                $resolved[$name]['name'] = $name;
            }
        }

        return \array_merge($resolved, $unnamed);
    }
}
