<?php

namespace bdk\Debug\Collector;

use bdk\Debug;
use bdk\Debug\Collector\HttpClientProxyListener;
use Psr\Http\Client\ClientInterface;

\bdk\Debug::getInstance()->proxyManager->autoloadProxyClass('Psr\Http\Client\ClientInterface');

/**
 * Log PSR-18 client request/response
 *
 * @mixin \bdk\Proxy\ProxyTrait
 * @mixin \Psr\Http\Client\ClientInterface
 */
class HttpClient extends \Psr_Http_Client_ClientInterfaceProxy
{
    /**
     * Constructor
     *
     * @param ClientInterface $client  PSR-18 client instance
     * @param Debug|null      $debug   (optional) Specify Debug instance
     *                                   if not passed, will create HttpClient channel on singleton instance
     *                                   if root channel is specified, will create a HttpClient channel
     * @param array           $options (optional) Specify collector options
     *
     * @SuppressWarnings(PHPMD.StaticAccess)
     */
    public function __construct(ClientInterface $client, $debug = null, $options = array())
    {
        \bdk\Debug\Utility\PhpType::assertType($debug, 'bdk\Debug|null', 'debug');

        $listener = new HttpClientProxyListener($debug, $options);

        $this->setSubject($client);
        $this->setListener($listener);
    }
}
