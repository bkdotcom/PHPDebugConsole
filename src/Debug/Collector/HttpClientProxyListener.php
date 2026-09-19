<?php

namespace bdk\Debug\Collector;

use bdk\Debug\Collector\HttpMessageLogger;

/**
 * Listener for HttpClient (PSR-18) proxy
 */
class HttpClientProxyListener extends AbstractProxyListener
{
    /** @var HttpMessageLogger */
    private $httpMessageLogger;

    /** @var array<string,mixed> */
    protected $options = array(
        'channelKey' => 'HttpClient',
        'channelOptions' => array(
            'channelIcon' => ':send-receive:',
            'channelName' => 'HttpClient',
        ),
        'inclRequestBody' => false,
        'inclResponseBody' => false,
        'prettyResponseBody' => true,
    );

    /**
     * {@inheritDoc}
     */
    public function __construct($debug = null, array $options = array())
    {
        parent::__construct($debug, $options);
        $this->httpMessageLogger = new HttpMessageLogger($this->debug, $this->options);
    }

    /**
     * Log call to `sendRequest`
     *
     * @return void
     */
    protected function afterCallSendRequest()
    {
        $request = $this->arguments[0];
        $this->httpMessageLogger->logRequest($request);
        if ($this->exception) {
            $this->debug->error(\get_class($this->exception), $this->exception->getMessage());
        }
        $this->httpMessageLogger->logResponse($this->result);
        $this->debug->groupEnd();
    }
}
