<?php

namespace bdk\Debug\Collector;

use bdk\Debug;
use bdk\Debug\AbstractComponent;
use bdk\HttpMessage\Utility\ContentType;
use bdk\HttpMessage\Utility\Stream as StreamUtility;
use Exception;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Http-Message logging helpers
 */
class HttpMessageLogger extends AbstractComponent
{
    /** @var array<string,mixed> */
    protected $cfg = array(
        'asyncResponseWithRequest' => true,
        'channelKey' => 'http',
        'channelOptions' => array(
            'channelIcon' => ':send-receive:',
            'channelName' => 'channel.http|trans',
        ),
        'iconAsync' => ':asynchronous:',
        'idPrefix' => '',
        'inclRequestBody' => false,
        'inclResponseBody' => false,
        'prettyRequestBody' => true,
        'prettyResponseBody' => true,
    );

    /** @var Debug */
    protected $debug;

    /** @var array<string,mixed> */
    private $requestInfoDefault = array(
        'isAsynchronous' => false,
        'requestId' => null,
    );

    /**
     * Constructor
     *
     * @param Debug|null $debug Debug instance
     * @param array      $cfg   Configuration options
     */
    public function __construct($debug = null, array $cfg = array())
    {
        \bdk\Debug\Utility\PhpType::assertType($debug, 'bdk\Debug|null', 'debug');
        $this->setCfg($cfg);
        if (!$debug) {
            $debug = Debug::getChannel($this->cfg['channelKey'], $this->cfg['channelOptions']);
        } elseif ($debug === $debug->rootInstance) {
            $debug = $debug->getChannel($this->cfg['channelKey'], $this->cfg['channelOptions']);
        }
        // $debug->eventManager->subscribe(Debug::EVENT_OUTPUT_LOG_ENTRY, [$this, 'onOutputLogEntry']);
        $this->debug = $debug;
    }

    /**
     * Log message (request or response) body
     *
     * @param MessageInterface $message    Request or Response
     * @param array            $metaAppend (optional) Meta info to pass to log method
     *
     * @return void
     */
    public function logBody(MessageInterface $message, $metaAppend = array())
    {
        $label = $message instanceof RequestInterface
            ? $this->debug->i18n->trans('request.body')
            : $this->debug->i18n->trans('response.body');
        $metaAppend = Debug::meta($metaAppend);
        $this->debug->log(
            $label,
            $this->getBody($message),
            $this->debug->meta('redact'),
            $metaAppend
        );
    }

    /**
     * Log message (request or response) headers
     *
     * @param MessageInterface $message    Request or Response
     * @param bool             $asTable    (false) Log as table (true) or string (false)
     * @param array            $metaAppend (optional) Meta info to pass to log method
     *
     * @return void
     */
    public function logHeaders(MessageInterface $message, $asTable = false, $metaAppend = array())
    {
        $label = $message instanceof RequestInterface
            ? $this->debug->i18n->trans('request.headers')
            : $this->debug->i18n->trans('response.headers');
        $metaAppend = Debug::meta($metaAppend);
        $asTable
            ? $this->debug->table($label, $this->buildHeadersTableValues($message), $metaAppend)
            : $this->debug->log($label, $this->buildHeadersString($message), $metaAppend);
    }

    /**
     * Log request headers and request body
     *
     * @param RequestInterface $request     Request
     * @param array            $requestInfo Request information
     *
     * @return void
     */
    public function logRequest(RequestInterface $request, array $requestInfo = array())
    {
        $requestInfo = \array_merge($this->requestInfoDefault, $requestInfo);
        $this->debug->groupCollapsed(
            $this->debug->getCfg('channelName', Debug::CONFIG_DEBUG),
            $request->getMethod(),
            (string) $request->getUri(),
            $this->debug->meta(array(
                'icon' => $this->cfg['channelOptions']['channelIcon'],
                'id' => $requestInfo['requestId']
                    ? $this->cfg['idPrefix'] . $requestInfo['requestId']
                    : null,
                'redact' => true,
            ))
        );
        if ($requestInfo['isAsynchronous']) {
            $this->debug->info('asynchronous', $this->debug->meta('icon', $this->cfg['iconAsync']));
        }
        $this->logHeaders($request);
        if ($this->testLogRequestBody($request)) {
            $this->logBody($request);
        }
        // start timer
        $this->debug->time($this->cfg['channelKey'] . ':' . $requestInfo['requestId']);
        if ($requestInfo['isAsynchronous']) {
            $this->debug->groupEnd();
        }
    }

    /**
     * Log request headers and request body
     *
     * @param ResponseInterface|null $response     Response
     * @param array                  $requestInfo  Request information
     * @param Exception|null         $rejectReason Response exception
     *
     * @return void
     */
    public function logResponse($response = null, array $requestInfo = array(), $rejectReason = null)
    {
        \bdk\Debug\Utility\PhpType::assertType($response, 'Psr\Http\Message\ResponseInterface|null', 'response');
        \bdk\Debug\Utility\PhpType::assertType($rejectReason, 'Exception|null', 'rejectReason');
        $requestInfo = \array_merge($this->requestInfoDefault, $requestInfo);

        $duration = $this->debug->timeEnd($this->cfg['channelKey'] . ':' . $requestInfo['requestId'], false);
        $metaAppend = $requestInfo['isAsynchronous'] && $this->cfg['asyncResponseWithRequest'] && $requestInfo['requestId']
            ? $this->debug->meta('appendGroup', $this->cfg['idPrefix'] . $requestInfo['requestId'])
            : $this->debug->meta();
        if ($rejectReason) {
            $message = \preg_replace('/ response:\n.*$/s', '', $rejectReason->getMessage());
            $this->debug->warn(\get_class($rejectReason), $rejectReason->getCode(), $message, $metaAppend);
        }
        $this->debug->time($duration, $metaAppend);
        if (!$response) {
            return;
        }
        $this->logHeaders($response, false, $metaAppend);
        if ($this->cfg['inclResponseBody']) {
            $this->logBody($response, $metaAppend);
        }
    }

    /**
     * Get the request/response headers as a key=>value array
     *
     * @param MessageInterface $message Request or Response
     *
     * @return array<string,mixed> key=>value array
     */
    protected function buildHeadersTableValues(MessageInterface $message)
    {
        $headers = $this->debug->redactHeaders($message->getHeaders());
        \ksort($headers, SORT_NATURAL);
        return \array_map(function ($vals) {
            $val = \join(', ', $vals);
            if (\is_numeric($val)) {
                $val = $this->debug->abstracter->crateWithVals($val, array(
                    'attribs' => array(
                        'class' => 'text-left',
                    ),
                ));
            }
            return $val;
        }, $headers);
    }

    /**
     * Build request header string
     *
     * Returned string is redacted
     *
     * @param MessageInterface $message Request or Response
     *
     * @return string
     */
    protected function buildHeadersString(MessageInterface $message)
    {
        $headers = $this->debug->redactHeaders($message->getHeaders());
        $result = $this->getHeaderStartLine($message) . "\r\n";
        foreach ($headers as $name => $values) {
            $result .= $name . ': ' . \implode(', ', $values) . "\r\n";
        }
        return \rtrim($result);
    }

    /**
     * Get the request/response body
     *
     * Will return formatted Abstraction if html/json/xml
     *
     * @param MessageInterface $message request or response
     *
     * @return \bdk\Debug\Abstraction\Abstraction|string|null
     */
    protected function getBody(MessageInterface $message)
    {
        $contentType = $message->getHeaderLine('Content-Type');
        $body = StreamUtility::getContents($message->getBody());
        $prettify = $message instanceof RequestInterface
            ? $this->cfg['prettyRequestBody']
            : $this->cfg['prettyResponseBody'];
        if ($contentType === ContentType::FORM) {
            return $this->debug->abstracter->getAbstraction($body, null, [
                \bdk\Debug\Abstraction\Type::TYPE_STRING,
                \bdk\Debug\Abstraction\Type::TYPE_STRING_FORM,
            ]);
        }
        return $prettify
            ? $this->debug->prettify($body, $contentType)
            : $body;
    }

    /**
     * Get the request line (for request) or status line (for response)
     *
     * @param RequestInterface|ResponseInterface $message Request or Response
     *
     * @return string
     */
    private function getHeaderStartLine($message)
    {
        \bdk\Debug\Utility\PhpType::assertType($message, 'Psr\Http\Message\RequestInterface|Psr\Http\Message\ResponseInterface', 'message');
        return $message instanceof RequestInterface
            ? \trim($message->getMethod()
                . ' ' . $this->debug->redact($message->getRequestTarget()))
                . ' HTTP/' . $message->getProtocolVersion()
            : 'HTTP/' . $message->getProtocolVersion()
                . ' ' . $message->getStatusCode()
                . ' ' . $message->getReasonPhrase();
    }

    /**
     * Should we log the request body?
     *
     * @param RequestInterface $request Request
     *
     * @return bool
     */
    private function testLogRequestBody(RequestInterface $request)
    {
        if ($this->cfg['inclRequestBody'] === false) {
            return false;
        }
        $body = $this->getBody($request);
        $method = $request->getMethod();
        $methodHasBody = $this->debug->utility->httpMethodHasBody($method);
        return $methodHasBody !== false || $body !== '';
    }
}
