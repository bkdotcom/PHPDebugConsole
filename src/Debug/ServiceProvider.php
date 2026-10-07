<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2025 Brad Kent
 * @since     3.0b1
 */

namespace bdk\Debug;

use bdk\Container;
use bdk\Container\ServiceProviderInterface;
use bdk\Debug;
use bdk\HttpMessage\ServerRequestExtended;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Register service
 */
class ServiceProvider implements ServiceProviderInterface
{
    protected $utilities = [
        'arrayUtil',
        'errorLevel',
        'findExit',
        'html',
        'php',
        'phpDoc',
        'proxyManager',
        'reflection',
        'sql',
        'sqlQueryAnalysis',
        'stopWatch',
        'stringUtil',
        'utf8',
        'utility',
    ];

    /**
     * Register services and factories
     *
     * @param Container $container Container instance
     *
     * @return void
     */
    public function register(Container $container)
    {
        $this->registerCore($container);
        $this->registerRoutes($container);
        $this->registerUtilities($container);
        $this->registerMisc($container);

        /*
            These "services" are reused between channels
        */
        $container['services'] = \array_merge($this->utilities, [
            'backtrace',
            'cache',
            'configNormalizer',
            'data',
            'errorHandler',
            'i18n',
            'pluginHighlight',
            'response',  // app may provide \Psr\Http\Message\ResponseInterface
            'serverRequest', // app may provide \Psr\Http\Message\ServerRequestInterface
        ]);
    }

    /**
     * Register "core"
     *
     * @param Container $container Container instance
     *
     * @return void
     */
    protected function registerCore(Container $container) // phpcs:ignore SlevomatCodingStandard.Functions.FunctionLength, SlevomatCodingStandard.Complexity.Cognitive
    {
        $container['abstracter'] = static function (Container $container) {
            $debug = $container['debug'];
            return new \bdk\Debug\Abstraction\Abstracter($debug, $debug->getCfg('abstracter', Debug::CONFIG_INIT));
        };
        $container['assetManager'] = static function (Container $container) {
            $debug = $container['debug'];
            return new \bdk\Debug\Route\Html\AssetManager($debug);
        };
        $container['backtrace'] = static function (Container $container) {
            $debug = $container['debug'];
            $backtrace = $debug->errorHandler->backtrace;
            $backtrace->addInternalClass([
                'bdk\\Debug',
                'bdk\\Proxy',
            ]);
            return $backtrace;
        };
        $container['cache'] = static function (Container $container) {
            $cacheDir = $container['debug']->getCfg('cacheDir', Debug::CONFIG_DEBUG);
            $fileSystemCache = new \bdk\Cache\FileSystem($cacheDir);
            // convert to PSR-16 via proxy
            $proxyManager = new \bdk\Proxy\Manager();
            return $proxyManager->buildFromClassName('Psr\SimpleCache\CacheInterface')
                ->setSubject($fileSystemCache);
        };
        $container['config'] = static function (Container $container) {
            return new \bdk\Debug\Config($container['debug'], $container['debug']->configNormalizer);
        };
        $container['configNormalizer'] = static function (Container $container) {
            return new \bdk\Debug\ConfigNormalizer($container['debug']);
        };
        $container['data'] = static function (Container $container) {
            return new \bdk\Debug\Data($container['debug']);
        };
        $container['errorHandler'] = static function (Container $container) {
            $debug = $container['debug'];
            $existingInstance = \bdk\ErrorHandler::getInstance();
            $cfg = \array_merge(array(
                'emailer' => array(
                    'emailBacktraceDumper' => static function ($backtrace) use ($debug) {
                        $backtrace = \array_map(static function ($frame) {
                            if (empty($frame['evalLine'])) {
                                unset($frame['evalLine']);
                            }
                            if (!empty($frame['context'])) {
                                $frame['context'] = \array_map(static function ($line) {
                                    return \rtrim($line, "\n");
                                }, $frame['context']);
                            }
                            return $frame;
                        }, $backtrace);
                        $maxDepthBak = $debug->setCfg('maxDepth', 4, Debug::CONFIG_NO_PUBLISH);
                        $traceStr = $debug->getDump('text')->valDumper->dump($backtrace);
                        $debug->setCfg('maxDepth', $maxDepthBak, Debug::CONFIG_NO_PUBLISH | Debug::CONFIG_NO_RETURN);
                        return $traceStr;
                    },
                ),
                'onEUserError' => null, // don't halt script / log E_USER_ERROR to system_log when 'continueToNormal'
            ), $debug->getCfg('errorHandler', Debug::CONFIG_INIT));
            if ($existingInstance) {
                $existingInstance->setCfg($cfg);
                return $existingInstance;
            }
            return new \bdk\ErrorHandler($debug->eventManager, $cfg);
        };
        $container['eventManager'] = static function () {
            return new \bdk\PubSub\Manager();
        };
        $container['i18n'] = static function (Container $container) {
            return new \bdk\I18n(
                $container['serverRequest'],
                $container['debug']->getCfg('i18n', Debug::CONFIG_DEBUG)
            );
        };
        $container['pluginManager'] = static function () {
            return new \bdk\Debug\Plugin\Manager();
        };
        $container['proxyManager'] = static function (Container $container) {
            $debug = $container['debug'];
            // treat the proxy classes as "internal"
            $debug->addPlugin(new \bdk\Debug\Plugin\ProxyHooks($debug));
            $cache = $container['cache'];
            return new \bdk\Proxy\Manager($cache);
        };
    }

    /**
     * Register miscellaneous services
     *
     * @param Container $container Container instance
     *
     * @return void
     */
    protected function registerMisc(Container $container)
    {
        $container['logger'] = static function (Container $container) {
            $debug = $container['debug'];
            return new \bdk\Debug\Psr3\Logger($debug);
        };
        $container['middleware'] = static function (Container $container) {
            $debug = $container['debug'];
            return new \bdk\Debug\Psr15\Middleware($debug);
        };
        $container['pluginHighlight'] = static function () {
            return new \bdk\Debug\Plugin\Highlight();
        };

        $container['response'] = null; // app may provide \Psr\Http\Message\ResponseInterface
        // response is immutable and we want to be able to update container with current response
        $container->allowOverride('response');

        $container['serverRequest'] = static function () {
            // should return instance of either
            //    \Psr\Http\Message\ServerRequestInterface
            //    or
            //    \bdk\HttpMessage\ServerRequestExtendedInterface
            // we'll ensure it becomes a ServerRequestExtended instance
            return \bdk\HttpMessage\Utility\ServerRequest::fromGlobals();
        };
        // ensure that PHPDebugConsole receives ServerRequestExtended
        $container->extend('serverRequest', static function (ServerRequestInterface $serverRequest) {
            return ServerRequestExtended::fromServerRequest($serverRequest);
        });
    }

    /**
     * Register route services
     *
     * @param Container $container Container instance
     *
     * @return void
     */
    protected function registerRoutes(Container $container)
    {
        $container['routeWamp'] = static function (Container $container) {
            $debug = $container['debug'];
            try {
                $wampPublisher = $container['wampPublisher'];
                // @codeCoverageIgnoreStart
            } catch (RuntimeException $e) {
                throw new RuntimeException($debug->i18n->trans('wamp.publisher-required'));
                // @codeCoverageIgnoreEnd
            }
            return new \bdk\Debug\Route\Wamp($debug, $wampPublisher);
        };
        $container['wampPublisher'] = static function (Container $container) {
            $debug = $container['debug'];
            // @codeCoverageIgnoreStart
            if (\class_exists('bdk\\WampPublisher') === false) {
                throw new RuntimeException($debug->i18n->trans('wamp.publisher-not-installed'));
            }
            return new \bdk\WampPublisher(
                $debug->getCfg('wampPublisher', Debug::CONFIG_INIT)
            );
            // @codeCoverageIgnoreEnd
        };
    }

    /**
     * Register utility services
     *
     * @param Container $container Container instance
     *
     * @return void
     */
    protected function registerUtilities(Container $container) // phpcs:ignore SlevomatCodingStandard.Functions.FunctionLength
    {
        $container['bdk\Utility\ArrayUtil'] = static function () {
            return new \bdk\Utility\ArrayUtil();
        };
        $container->addAlias('arrayUtil', 'bdk\Utility\ArrayUtil');

        $container['bdk\Utility\ErrorLevel'] = static function () {
            return new \bdk\Utility\ErrorLevel();
        };
        $container->addAlias('errorLevel', 'bdk\Utility\ErrorLevel');

        $container['bdk\Utility\FindExit'] = static function () {
            return new \bdk\Utility\FindExit();
        };
        $container->addAlias('findExit', 'bdk\Utility\FindExit');

        $container['bdk\Utility\Html'] = static function () {
            return new \bdk\Utility\Html();
        };
        $container->addAlias('html', 'bdk\Utility\Html');

        $container['bdk\Utility\Php'] = static function () {
            return new \bdk\Utility\Php();
        };
        $container->addAlias('php', 'bdk\Utility\Php');

        $container['bdk\Utility\PhpDoc'] = static function () {
            return new \bdk\Utility\PhpDoc();
        };
        $container->addAlias('phpDoc', 'bdk\Utility\PhpDoc');

        $container['bdk\Utility\Reflection'] = static function () {
            return new \bdk\Utility\Reflection();
        };
        $container->addAlias('reflection', 'bdk\Utility\Reflection');

        $container['bdk\Utility\Sql'] = static function () {
            return new \bdk\Utility\Sql();
        };
        $container->addAlias('sql', 'bdk\Utility\Sql');

        $container['bdk\Utility\SqlQueryAnalysis'] = static function () {
            return new \bdk\Utility\SqlQueryAnalysis();
        };
        $container->addAlias('sqlQueryAnalysis', 'bdk\Utility\SqlQueryAnalysis');

        $container['bdk\Utility\StopWatch'] = static function (Container $container) {
            $debug = $container['debug'];
            return new \bdk\Utility\StopWatch(array(
                'requestTime' => $debug->getServerParam('REQUEST_TIME_FLOAT'),
            ));
        };
        $container->addAlias('stopWatch', 'bdk\Utility\StopWatch');

        $container['bdk\Utility\StringUtil'] = static function () {
            return new \bdk\Utility\StringUtil();
        };
        $container->addAlias('stringUtil', 'bdk\Utility\StringUtil');

        $container['bdk\Utility\Utf8'] = static function () {
            return new \bdk\Utility\Utf8();
        };
        $container->addAlias('utf8', 'bdk\Utility\Utf8');

        $container['bdk\Utility'] = static function () {
            return new \bdk\Utility();
        };
        $container->addAlias('utility', 'bdk\Utility');
    }
}
