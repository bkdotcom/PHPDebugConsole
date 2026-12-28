<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     2.3
 */

namespace bdk\Debug\Psr3;

use bdk\Debug;

\bdk\Debug::getInstance()->proxyManager->autoloadProxyClass('Psr\Log\LoggerInterface');

/**
 * PSR-3 Logger implementation
 */
class Logger extends \Psr_Log_LoggerInterfaceProxy
{
    /**
     * Constructor
     *
     * @param Debug|null $debug Debug instance
     *
     * @SuppressWarnings(PHPMD.StaticAccess)
     */
    public function __construct($debug = null)
    {
        \bdk\Utility\PhpType::assertType($debug, 'bdk\Debug|null', 'debug');

        $loggerImplementation = new \bdk\Debug\Psr3\LoggerImplementation($debug);

        $this->setSubject($loggerImplementation);
    }
}
