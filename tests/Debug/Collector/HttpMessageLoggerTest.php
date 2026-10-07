<?php

namespace bdk\Test\Debug\Collector;

use bdk\Debug\Abstraction\Abstracter;
use bdk\Debug\Abstraction\Type;
use bdk\Debug\Collector\HttpMessageLogger;
use bdk\HttpMessage\Request;
use bdk\HttpMessage\Response;
use bdk\HttpMessage\Stream;
use bdk\Test\Debug\DebugTestFramework;

/**
 * PHPUnit tests HttpMessageLogger
 *
 * @covers \bdk\Debug\Collector\HttpMessageLogger
 */
class HttpMessageLoggerTest extends DebugTestFramework
{
    public function testLogHeadersAsTable()
    {
        $logger = $this->getLogger(array(
            'inclRequestBody' => true,
            'inclResponseBody' => true,
        ));
        $request = (new Request('GET', 'http://example.com/'))
            ->withHeader('foo', 'bar')
            ->withHeader('X-INT', '42');
        $logger->logHeaders($request, true);
        self::assertLogEntries(array(
            array(
                'method' => 'table',
                'args' => [
                    array(


                        'caption' => 'request headers',
                        'debug' => Abstracter::ABSTRACTION,
                        'header' => [
                            '',
                            'value',
                        ],
                        'meta' => array(
                            'class' => null,
                            'columns' => array(
                                array(
                                    'attribs' => array(
                                        'class' => ['t_key'],
                                        'scope' => 'row',
                                    ),
                                    'key' => \bdk\Table\Factory::KEY_INDEX,
                                    'tagName' => 'th',
                                ),
                                array(
                                    'key' => \bdk\Table\Factory::KEY_SCALAR,
                                ),
                            ),
                            // 'haveObjectRow' => false,
                            'sortable' => true,
                        ),
                        'rows' => array(
                            [
                                'Host',
                                'example.com',
                            ],
                            [
                                'X-INT',
                                array(
                                    'attribs' => array(
                                        'class' => ['text-left'],
                                    ),
                                    'brief' => false,
                                    'debug' => Abstracter::ABSTRACTION,
                                    'type' => Type::TYPE_STRING,
                                    'typeMore' => Type::TYPE_STRING_NUMERIC,
                                    'value' => '42',
                                ),
                            ],
                            [
                                'foo',
                                'bar',
                            ],
                        ),
                        'type' => Type::TYPE_TABLE,
                        'value' => null,
                    ),
                ],
                'meta' => array(
                    'channel' => 'general.http',
                ),
            ),
        ));
    }

    public function testLogRequest()
    {
        $logger = $this->getLogger(array(
            'inclRequestBody' => true,
            'inclResponseBody' => true,
        ));
        // , array('Content-Type' => 'application/json'), \json_encode(array('foo' => 'bar'), JSON_PRETTY_PRINT));
        $request = (new Request('POST', 'http://example.com/'))
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody(new Stream(\http_build_query(array(
                'foo' => 'bar',
                'things' => ['toy', 'game', 'yo-yo'],
            ))));
        $logger->logRequest($request);
        self::assertLogEntries(array(
            array(
                'method' => 'groupCollapsed',
                'args' => [
                    'http',
                    'POST',
                    'http://example.com/',
                ],
                'meta' => array(
                    'channel' => 'general.http',
                    'icon' => 'fa fa-exchange',
                    'redact' => true,
                ),
            ),
            array(
                'method' => 'log',
                'args' => [
                    'request headers',
                    'POST / HTTP/1.1' . "\r\n"
                        . 'Host: example.com' . "\r\n"
                        . 'Content-Type: application/x-www-form-urlencoded',
                ],
                'meta' => array(
                    'channel' => 'general.http',
                ),
            ),
            array(
                'method' => 'log',
                'args' => [
                    'request body',
                    array(
                        'brief' => false,
                        'debug' => Abstracter::ABSTRACTION,
                        'type' => Type::TYPE_STRING,
                        'typeMore' => TYPE::TYPE_STRING_FORM,
                        'value' => 'foo=bar&things%5B0%5D=toy&things%5B1%5D=game&things%5B2%5D=yo-yo',
                        'valueDecoded' => array(
                            'foo' => 'bar',
                            'things' => array(
                                'toy',
                                'game',
                                'yo-yo',
                            ),
                        ),
                    ),
                ],
                'meta' => array(
                    'channel' => 'general.http',
                    'redact' => true,
                ),
            ),
        ));
    }

    public function testLogRequestNoInclBody()
    {
        $logger = $this->getLogger(array(
            'inclRequestBody' => false,
        ));
        $request = (new Request('POST', 'http://example.com/'))
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody(new Stream(\http_build_query(array(
                'foo' => 'bar',
                'things' => ['toy', 'game', 'yo-yo'],
            ))));
        $logger->logRequest($request);
        self::assertLogEntries(array(
            array(
                'method' => 'groupCollapsed',
                'args' => [
                    'http',
                    'POST',
                    'http://example.com/',
                ],
                'meta' => array(
                    'channel' => 'general.http',
                    'icon' => 'fa fa-exchange',
                    'redact' => true,
                ),
            ),
            array(
                'method' => 'log',
                'args' => [
                    'request headers',
                    'POST / HTTP/1.1' . "\r\n"
                        . 'Host: example.com' . "\r\n"
                        . 'Content-Type: application/x-www-form-urlencoded',
                ],
                'meta' => array(
                    'channel' => 'general.http',
                ),
            ),
        ));
    }

    public function testLogResponse()
    {
        $logger = $this->getLogger(array(
            'inclRequestBody' => true,
            'inclResponseBody' => true,
        ));
        $response = (new Response(200))
            ->withHeader('Content-Type', 'application/json; charset="utf-8"')
            ->withBody(new Stream(\json_encode(array(
                'foo' => 'bar',
                'ding' => 'dong',
                'candy' => 'corn',
                'dingus' => 'extruded plastic',
            ))));
        //, ['X-Foo' => 'Bar'], 'Hello World');
        $logger->logResponse($response);
        self::assertLogEntries(array(
            array(
                'method' => 'log',
                'args' => [
                    'response headers',
                    'HTTP/1.1 200 OK' . "\r\n" . 'Content-Type: application/json; charset="utf-8"',
                ],
                'meta' => array(
                    'channel' => 'general.http',
                ),
            ),
            array(
                'method' => 'log',
                'args' => [
                    'response body',
                    array(
                        'attribs' => array(
                            'class' => [
                                'highlight',
                                'language-json',
                                'no-quotes',
                            ],
                        ),
                        'brief' => false,
                        'contentType' => 'application/json; charset="utf-8"',
                        'debug' => Abstracter::ABSTRACTION,
                        'prettified' => true,
                        'prettifiedTag' => true,
                        'type' => Type::TYPE_STRING,
                        'typeMore' => Type::TYPE_STRING_JSON,
                        'value' => '{
                            "foo": "bar",
                            "ding": "dong",
                            "candy": "corn",
                            "dingus": "extruded plastic"
                        }',
                        'valueDecoded' => array(
                            'foo' => 'bar',
                            'ding' => 'dong',
                            'candy' => 'corn',
                            'dingus' => 'extruded plastic',
                        ),
                    ),
                ],
                'meta' => array(
                    'channel' => 'general.http',
                    'redact' => true,
                ),
            ),
        ));
    }

    public function testLogResponseEmpty()
    {
        $logger = $this->getLogger(array(
            'inclRequestBody' => true,
            'inclResponseBody' => true,
        ));
        $logger->logResponse(null);
        $logEntries = self::getLogEntries();
        self::assertEmpty($logEntries);
    }

    public function testLogResponseAsyncRejected()
    {
        $logger = $this->getLogger(array(
            'inclRequestBody' => true,
            'inclResponseBody' => true,
        ));
        $exception = new \Exception('no work');
        $response = (new Response(200))
            ->withHeader('Content-Type', 'text/plain; charset="utf-8"')
            ->withBody(new Stream('Brad was here'));
        $opts = array(
            'isAsynchronous' => true,
            'requestId' => 'qwerty',
        );
        $line = __LINE__ + 1;
        $logger->logResponse($response, $opts, $exception);
        // $logEntries = self::getLogEntries();
        self::assertLogEntries(array(
            array(
                'method' => 'warn',
                'args' => [
                    'Exception',
                    0,
                    'no work',
                ],
                'meta' => array(
                    'appendGroup' => 'qwerty',
                    'channel' => 'general.http',
                    'file' => __FILE__,
                    'line' => $line,
                    'uncollapse' => true,
                ),
            ),
            array(
                'method' => 'log',
                'args' => [
                    'response headers',
                    'HTTP/1.1 200 OK' . "\r\n" . 'Content-Type: text/plain; charset="utf-8"',
                ],
                'meta' => array(
                    'appendGroup' => 'qwerty',
                    'channel' => 'general.http',
                ),
            ),
            array(
                'method' => 'log',
                'args' => [
                    'response body',
                    'Brad was here',
                ],
                'meta' => array(
                    'appendGroup' => 'qwerty',
                    'channel' => 'general.http',
                    'redact' => true,
                ),
            ),
        ));
    }

    private function getLogger($options = array())
    {
        return new HttpMessageLogger($this->debug, $options);
    }
}
