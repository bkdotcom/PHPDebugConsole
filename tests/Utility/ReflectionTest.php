<?php

namespace bdk\Test\Utility;

use bdk\PhpUnitPolyfill\ExpectExceptionTrait;
use bdk\Utility\Reflection;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionObject;
use ReflectionProperty;
use Reflector;

function testFunc()
{
}

/**
 * PHPUnit tests for Reflection utility class
 *
 * @covers \bdk\Utility\Reflection
 *
 * @SuppressWarnings(PHPMD.StaticAccess)
 * @phpcs:disable SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys.IncorrectKeyOrder
 */
class ReflectionTest extends TestCase
{
    use ExpectExceptionTrait;

    private static $staticBackup = array();

    public static function setUpBeforeClass(): void
    {
        $staticBackup = array(
            '\bdk\Test\Debug\Fixture\TestObj' => array(
                'propStatic' => Reflection::propGet('\bdk\Test\Debug\Fixture\TestObj', 'propStatic'),
            ),
        );
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$staticBackup as $classname => $props) {
            foreach ($props as $prop => $val) {
                Reflection::propSet($classname, $prop, $val);
            }
        }
    }

    public function testMethodDefaultArgs()
    {
        $args = Reflection::getMethodDefaultArgs('bdk\Debug\Plugin\Method\Clear::clear');
        self::assertSame(array(
            'bitmask' => \bdk\Debug::CLEAR_LOG,
        ), $args);

        $args = Reflection::getMethodDefaultArgs('bdk\Debug\Plugin\Method\Trace::trace');
        self::assertSame(array(
            'inclContext' => false,
            'caption' => null,
            'limit' => 0,
            'trace' => null,
        ), $args);
    }

    /**
     * @dataProvider providerTests
     */
    public function testReflector($what, $returnSelf, $expect)
    {
        $reflector = Reflection::getReflector($what, $returnSelf);

        if ($expect['instanceOf'] === false) {
            self::assertFalse($reflector);
            return;
        }

        self::assertInstanceOf($expect['instanceOf'], $reflector);
        self::assertSame($expect['classname'], Reflection::classname($reflector));
        \set_error_handler(static function ($errNo, $errStr, $file, $line) {});
        self::assertSame($expect['hash'], Reflection::hash($reflector));
        \restore_error_handler();
        // if (PHP_VERSION_ID > 80400) {
            // self::assertInstanceOf('ErrorException', $caughtException);
            // self::assertSame('Method bdk\Utility\Reflection::hash() is deprecated since 3.6, No replacement', $caughtException->getMessage());
        // }
    }

    /**
     * @dataProvider providerPropGet
     */
    public function testPropGet($obj, $prop, $expect)
    {
        if ($expect instanceof \Exception) {
            $this->expectException(\get_class($expect));
            $this->expectExceptionMessage($expect->getMessage());
        }
        $return = Reflection::propGet($obj, $prop);
        self::assertSame($expect, $return);
    }

    /**
     * @dataProvider providerPropSet
     */
    public function testPropSet($obj, $prop, $val, $expect = null)
    {
        if ($expect instanceof \Exception) {
            $this->expectException(\get_class($expect));
            $this->expectExceptionMessage($expect->getMessage());
        }
        Reflection::propSet($obj, $prop, $val);
        self::assertSame($val, Reflection::propGet($obj, $prop));
    }

    public function providerPropGet()
    {
        $testObj = new \bdk\Test\Debug\Fixture\TestObj();
        $classname = \get_class($testObj);
        return array(
            'obj.instanceVal' => array($testObj, 'propPrivate', 'redefined in Test (private)'),
            'obj.staticVal' => array($testObj, 'propStatic', 'I\'m Static'),
            'obj.bogusProp' => array($testObj, 'noSuchProp', new \RuntimeException('Property ' . $classname . '::$noSuchProp is not defined')),
            'classname.instanceVal' => array($classname, 'propPrivate', new \InvalidArgumentException('propGet: object must be provided to retrieve value of bdk\Test\Debug\Fixture\TestObj::$propPrivate')),
            'classname.staticVal' => array($classname, 'propStatic', 'I\'m Static'),
            'classname.bogusProp' => array($classname, 'noSuchProp', new \OutOfBoundsException('Property ' . $classname . '::$noSuchProp is not defined')),
        );
    }

    public function providerPropSet()
    {
        $testObj = new \bdk\Test\Debug\Fixture\TestObj();
        $classname = \get_class($testObj);
        return array(
            'obj.instanceVal' => array($testObj, 'propPrivate', 'newVal 1'),
            'obj.staticVal' => array($testObj, 'propStatic', 'newVal 2'),
            'obj.bogusProp' => array($testObj, 'noSuchProp', 'irrelevant', new \RuntimeException('Property ' . $classname . '::$noSuchProp is not defined')),
            'classname.instanceVal' => array($classname, 'propPrivate', 'nocando', new \InvalidArgumentException('propSet: object must be provided to set value of bdk\Test\Debug\Fixture\TestObj::$propPrivate')),
            'classname.staticVal' => array($classname, 'propStatic', 'newVal 3'),
            'classname.bogusProp' => array($classname, 'noSuchProp', 'irrelevant', new \OutOfBoundsException('Property ' . $classname . '::$noSuchProp is not defined')),
        );
    }

    public function providerTests()
    {
        $testObj = new \bdk\Test\Debug\Fixture\TestObj();
        $classname = 'bdk\\Test\\Debug\\Fixture\\TestObj';

        $tests = array(
            'int' => array(
                123,
                false,
                array(
                    'instanceOf' => false,
                ),
            ),

            'bogus string' => array(
                'bogus string',
                false,
                array(
                    'instanceOf' => false,
                ),
            ),

            'function' => array(
                'var_dump()',
                false,
                array(
                    'instanceOf' => 'ReflectionFunction',
                    'classname' => null,
                    'hash' => \md5('var_dump()'),
                ),
            ),
            'functionNamespace' => array(
                __NAMESPACE__ . '\\testFunc()',
                false,
                array(
                    'instanceOf' => 'ReflectionFunction',
                    'classname' => null,
                    'hash' => \md5(__NAMESPACE__ . '\\testFunc()'),
                ),
            ),
            'functionUndefined' => array(
                'no_such_function()',
                false,
                array(
                    'instanceOf' => false,
                ),
            ),

            'reflectorSelf' => array(
                new ReflectionClass($testObj),
                true,
                array(
                    'instanceOf' => 'ReflectionClass',
                    'classname' => $classname,
                    'hash' => \md5($classname),
                ),
            ),
            'reflectorNotSelf' => array(
                new ReflectionClass($testObj),
                false,
                array(
                    'instanceOf' => 'ReflectionClass',
                    'classname' => 'ReflectionClass',
                    'hash' => \md5('ReflectionClass'),
                ),
            ),

            'classString' => array(
                'bdk\\Test\\Debug\\Fixture\\TestObj',
                false,
                array(
                    'instanceOf' => 'ReflectionClass',
                    'classname' => $classname,
                    'hash' => \md5($classname),
                ),
            ),
            'classStringUndefined' => array(
                'bdk\\Test\\Debug\\Fixture\\NoSuchClass',
                false,
                array(
                    'instanceOf' => false,
                ),
            ),

            'propertyString' => array(
                'bdk\\Test\\Debug\\Fixture\\TestObj::$someArray',
                false,
                array(
                    'instanceOf' => 'ReflectionProperty',
                    'classname' => $classname,
                    'hash' => \md5($classname . '::$someArray'),
                ),
            ),
            'propertyStringUndefined' => array(
                'bdk\\Test\\Debug\\Fixture\\TestObj::$noSuchProperty',
                false,
                array(
                    'instanceOf' => false,
                ),
            ),

            'methodString' => array(
                'bdk\\Test\\Debug\\Fixture\\TestObj::methodPublic()',
                false,
                array(
                    'instanceOf' => 'ReflectionMethod',
                    'classname' => $classname,
                    'hash' => \md5($classname . '::methodPublic()'),
                ),
            ),
            'methodStringUndefined' => array(
                'bdk\\Test\\Debug\\Fixture\\TestObj::noSuchProperty()',
                false,
                array(
                    'instanceOf' => false,
                ),
            ),

            'object' => array(
                $testObj,
                false,
                array(
                    'instanceOf' => 'ReflectionObject',
                    'classname' => $classname,
                    'hash' => \md5($classname),
                ),
            ),
        );

        if (PHP_VERSION_ID < 70100) {
            return $tests;
        }

        $tests['constantString'] = array(
            'bdk\\Test\\Debug\\Fixture\\TestObj::MY_CONSTANT',
            false,
            array(
                'instanceOf' => 'ReflectionClassConstant',
                'classname' => $classname,
                'hash' => \md5($classname . '::MY_CONSTANT'),
            ),
        );
        $tests['constantStringUndefined'] = array(
            'bdk\\Test\\Debug\\Fixture\\TestObj::NO_SUCH_CONSTANT',
            false,
            array(
                'instanceOf' => false,
            ),
        );

        if (PHP_VERSION_ID < 80100) {
            return $tests;
        }

        $tests = \array_merge($tests, array(
            'enumAsString' => array(
                'bdk\\Test\\Debug\\Fixture\\Enum\\Meals',
                false,
                array(
                    'instanceOf' => 'ReflectionEnum',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\Meals',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\Meals'),
                ),
            ),
            'enumUnitCase' => array(
                \bdk\Test\Debug\Fixture\Enum\Meals::DINNER,
                false,
                array(
                    'instanceOf' => 'ReflectionEnumUnitCase',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\Meals',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\Meals::DINNER'),
                ),
            ),
            'enumUnitCaseAsString' => array(
                'bdk\\Test\\Debug\\Fixture\\Enum\\Meals::DINNER',
                false,
                array(
                    'instanceOf' => 'ReflectionEnumUnitCase',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\Meals',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\Meals::DINNER'),
                ),
            ),

            'enumBackedAsString' => array(
                'bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked',
                false,
                array(
                    'instanceOf' => 'ReflectionEnum',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked'),
                ),
            ),
            'enumBackedCase' => array(
                \bdk\Test\Debug\Fixture\Enum\MealsBacked::DINNER,
                false,
                array(
                    'instanceOf' => 'ReflectionEnumBackedCase',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked::DINNER'),
                ),
            ),
            'enumBackedCaseAsString' => array(
                'bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked::DINNER',
                false,
                array(
                    'instanceOf' => 'ReflectionEnumBackedCase',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\MealsBacked::DINNER'),
                ),
            ),

            'enumConstantAsString' => array(
                'bdk\\Test\\Debug\\Fixture\\Enum\\Meals::REGULAR_CONSTANT',
                false,
                array(
                    'instanceOf' => 'ReflectionClassConstant',
                    'classname' => 'bdk\\Test\\Debug\\Fixture\\Enum\\Meals',
                    'hash' => \md5('bdk\\Test\\Debug\\Fixture\\Enum\\Meals::REGULAR_CONSTANT'),
                ),
            ),
        ));

        return $tests;
    }
}
