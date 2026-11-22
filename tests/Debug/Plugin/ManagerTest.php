<?php

namespace bdk\Test\Debug\Plugin;

use bdk\Debug;
use bdk\Debug\Plugin\Manager;
use bdk\PhpUnitPolyfill\AssertionTrait;
use bdk\PhpUnitPolyfill\ExpectExceptionTrait;
use bdk\PubSub\Event;
use PHPUnit\Framework\TestCase;

/**
 * @covers \bdk\Debug\Plugin\Manager
 * @covers \bdk\Debug\Route\Html\AssetManager
 */
class ManagerTest extends TestCase
{
    use AssertionTrait;
    use ExpectExceptionTrait;

    protected static $debug;
    protected static $manager;

    public static function setUpBeforeClass(): void
    {
        static::$debug = Debug::getInstance();
        static::$manager = new Manager();
        \bdk\Utility\Reflection::propSet(static::$manager, 'debug', static::$debug);
        $bootstrap = static::$manager->getSubscriptions()[Debug::EVENT_BOOTSTRAP];
        $bootstrap(new Event(static::$debug));
    }

    public static function tearDownAfterClass(): void
    {
        \array_map(static function ($plugin) {
            // \bdk\Debug::varDump('removing', \bdk\Utility\Php::getDebugType($plugin));
            static::$manager->removePlugin($plugin);
        }, static::$manager->getPlugins());
    }

    public function testAddInvalid()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('bdk\Debug\Plugin\Manager::addPlugin(): $plugin expects bdk\Debug\AssetProviderInterface|bdk\PubSub\SubscriberInterface.  stdClass provided');
        self::$manager->addPlugin(new \stdClass());
    }

    public function testRemoveNotExist()
    {
        $return = self::$manager->removePlugin('bogus');
        self::assertEquals(static::$debug, $return);
    }

    public function testRemoveInvalidArg()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('bdk\Debug\Plugin\Manager::removePlugin() expects string|bdk\Debug\AssetProviderInterface|bdk\PubSub\SubscriberInterface.  bool provided');
        self::$manager->removePlugin(true);
    }

    public function testGetInvalid()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('bdk\Debug\Plugin\Manager::getPlugin() expects string.  int provided');
        self::$manager->getPlugin(69);
    }

    public function testGetNotExist()
    {
        $this->expectException('OutOfBoundsException');
        $this->expectExceptionMessage('getPlugin(bogus) - no such plugin');
        self::$manager->getPlugin('bogus');
    }

    /*
    public function testAddPluginInterface()
    {
        $plugin = new Manager();
        $return = self::$manager->addPlugin($plugin);
        self::assertEquals(static::$debug, $return);
        self::assertEquals(static::$debug, \bdk\Utility\Reflection::propGet($plugin, 'debug'));
    }
    */

    public function testAddRemoveAssetProvider()
    {
        $routeHtml = static::$debug->getRoute('html');

        $highlightPlugin = new \bdk\Debug\Plugin\Highlight();

        // our debug singleton may already have registered highlight assetprovider
        // remove so we can see that it gets added
        // static::$debug->getRoute('html')->removeAssetProvider($plugin);
        static::$debug->removePlugin('highlight');

        $assetsBefore = static::$debug->assetManager->getAssets();
        $return = static::$debug->addPlugin($highlightPlugin, 'highlight');
        self::assertEquals(static::$debug, $return);

        $assetsAfter = static::$debug->assetManager->getAssets();

        $assetsNew = array(
            'css' => \array_diff($assetsAfter['css'], $assetsBefore['css']),
            'script' => \array_diff($assetsAfter['script'], $assetsBefore['script']),
        );

        self::assertCount(2, $assetsNew['css']);
        self::assertCount(2, $assetsNew['script']);

        static::$debug->removePlugin('highlight');
        $assetsAfter = static::$debug->assetManager->getAssets();
        self::assertEmpty(\array_merge(
            \array_intersect($assetsNew['css'], $assetsAfter['css']),
            \array_intersect($assetsNew['script'], $assetsAfter['script'])
        ));
    }

    public function testAddRemoveSubscriberInterface()
    {
        $called = array(
            'bootstrap' => 0,
            'pluginInit' => 0,
        );
        $plugin = new \bdk\Test\Debug\Fixture\Subscriber(array(
            Debug::EVENT_BOOTSTRAP => static function (Event $event) use (&$called) {
                $called['bootstrap'] ++;
            },
            Debug::EVENT_PLUGIN_INIT => static function (Event $event) use (&$called) {
                $called['pluginInit'] ++;
            },
        ));
        $return = self::$manager->addPlugin($plugin, 'test');
        self::assertEquals(static::$debug, $return);
        self::assertSame(array(
            'bootstrap' => 1,
            'pluginInit' => 1,
        ), $called);

        $return = self::$manager->removePlugin($plugin);
        self::assertEquals(static::$debug, $return);
        self::assertSame(array(
            'bootstrap' => 1,
            'pluginInit' => 1,
        ), $called);
    }

    public function testAddRoute()
    {
        $container = \bdk\Utility\Reflection::propGet(static::$debug, 'container');
        unset($container['routeServerLog']);
        $route = new \bdk\Debug\Route\ServerLog(static::$debug);
        self::assertFalse(self::$debug->data->get('isObBuffer'));
        $return = self::$manager->addPlugin($route);
        self::assertEquals(static::$debug, $return);
        self::assertEquals($route, self::$debug->routeServerLog);
        self::assertTrue(self::$debug->data->get('isObBuffer'));
        self::$debug->obEnd();
    }

    public function testAddPlugins()
    {
        self::$manager->addPlugins(array(
            'logFiles' => array(
                'class' => 'bdk\Debug\Plugin\LogFiles',
                'foo' => 'bar',
            ),
            'test' => 'bdk\Test\Debug\Fixture\Subscriber',
            'test2' => new \bdk\Test\Debug\Fixture\Subscriber(),
        ));
        self::assertSame('bar', self::$manager->getPlugin('logFiles')->getCfg('foo'));
    }

    public function testAddPluginsNoClass()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('plugins[highlight]: plugin array definition missing "class" value');
        self::$manager->addPlugins(array(
            'highlight' => array(),
        ));
    }

    public function testAddPluginsInvalid()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('plugins[highlight]: bdk\Debug\Plugin\Manager::addPlugin(): $plugin expects bdk\Debug\AssetProviderInterface|bdk\PubSub\SubscriberInterface.  stdClass provided');
        self::$manager->addPlugins(array(
            'highlight' => new \stdClass(),
        ));
    }

    public function testGetPlugins()
    {
        $plugins = static::$manager->getPlugins();
        self::assertIsArray($plugins);
    }
}
