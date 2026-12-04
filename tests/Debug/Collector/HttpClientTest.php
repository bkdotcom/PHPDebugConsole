<?php

namespace bdk\Test\Debug\Collector;

use bdk\Debug\Abstraction\Abstracter;
use bdk\Debug\Abstraction\Type;
use bdk\Debug\Collector\HttpClient;
use bdk\Test\Debug\DebugTestFramework;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

/**
 * PHPUnit tests for GuzzleMiddleware
 *
 * @covers \bdk\Debug\Collector\AbstractProxyListener
 * @covers \bdk\Debug\Collector\HttpClient
 * @covers \bdk\Debug\Collector\HttpClientProxyListener
 */
class HttpClientTest extends DebugTestFramework
{
    private $url = 'http://example.com/';

    public function setUp(): void
    {
        if (\interface_exists('Psr\Http\Client\ClientInterface') === false) {
            $this->markTestSkipped('HttpClientInterface not available');
        }
        parent::setUp();
    }

    public function testSendRequest()
    {
        $request = new Request('GET', $this->url, array('Content-Type' => 'application/json'), \json_encode(array('foo' => 'bar'), JSON_PRETTY_PRINT));
        $response = new Response(200, ['X-Foo' => 'Bar'], 'Hello World');
        $client = $this->getClient([
            $response, // mocked response
        ]);
        $response = $client->sendRequest($request);
        $this->assertInstanceOf('Psr\\Http\\Message\\ResponseInterface', $response);
        $htmlExpect = '<li class="m_group" data-channel="general.httpclient" data-icon="fa fa-exchange">
            <div class="group-header">%sHttpClient(%sGET%shttp://example.com/%s)</span></div>
            <ul class="group-body">
                <li class="m_log" data-channel="general.httpclient">%srequest headers</span> = <span class="t_string">GET / HTTP/1.1%A</li>
                <li class="m_log" data-channel="general.httpclient"><span class="no-quotes t_string">request body</span> = <span class="string-encoded tabs-container" data-type-more="json">
                    <nav role="tablist"><a class="nav-link" data-target=".tab-1" data-toggle="tab" role="tab">json</a><a class="active nav-link" data-target=".tab-2" data-toggle="tab" role="tab">parsed</a></nav>
                    <div class="tab-1 tab-pane" role="tabpanel"><span class="value-container" data-type="string"><span class="prettified">(prettified)</span> <span class="highlight language-json no-quotes t_string">{
                    &quot;foo&quot;: &quot;bar&quot;
                    }</span></span></div>
                    <div class="active tab-2 tab-pane" role="tabpanel"><span class="t_array"><span class="t_keyword">array</span><span class="t_punct">(</span>
                    <ul class="array-inner list-unstyled">
                    <li><span class="t_key">foo</span><span class="t_operator">=&gt;</span><span class="t_string">bar</span></li>
                    </ul><span class="t_punct">)</span></span></div>
                    </span></li>
                <li class="m_time" data-channel="general.httpclient"><span class="no-quotes t_string">time: %f %s</span></li>
                <li class="m_log" data-channel="general.httpclient"><span class="no-quotes t_string">response headers</span> = <span class="t_string">HTTP/1.1 200 OK<span class="ws_r"></span><span class="ws_n"></span>
                X-Foo: Bar</span></li>
                <li class="m_log" data-channel="general.httpclient"><span class="no-quotes t_string">response body</span> = <span class="t_string">Hello World</span></li>
            </ul>
            </li>';
        $this->outputTest(array(
            /*
            'html' => static function ($actual) use ($htmlExpect) {
                \bdk\Debug::varDump('actual', $actual);
                \bdk\Debug::varDump('expect', $htmlExpect);
                self::assertStringMatchesFormatNormalized('%A' . $htmlExpect . '%A', $actual);
            },
            */
            'html' => $htmlExpect,
            'wamp' => function ($messages) {
                $messages = \array_map(static function ($message) {
                    return array(
                        'method' => $message['args'][0],
                        'args' => $message['args'][1],
                    );
                }, $messages);
                $expect = array(
                    array(
                        'method' => 'groupCollapsed',
                        'args' => array(
                            'HttpClient',
                            'GET',
                            $this->url,
                        ),
                    ),
                    array(
                        'method' => 'log',
                        'args' => array(
                            'request headers',
                            $messages[1]['args'][1],
                        ),
                    ),
                    array(
                        'method' => 'log',
                        'args' => array(
                            'request body',
                            array(
                                'attribs' => array(
                                    'class' => ['highlight', 'language-json', 'no-quotes'],
                                ),
                                'brief' => false,
                                'contentType' => 'application/json',
                                'debug' => Abstracter::ABSTRACTION,
                                'prettified' => true,
                                'prettifiedTag' => true,
                                // 'strlen' => 20,
                                // 'strlenValue' => 20,
                                'type' => Type::TYPE_STRING,
                                'typeMore' => Type::TYPE_STRING_JSON,
                                'value' => '{' . "\n"
                                    . '    "foo": "bar"' . "\n"
                                    . '}',
                                'valueDecoded' => array(
                                    'foo' => 'bar',
                                ),
                            ),
                        ),
                    ),
                    array(
                        'method' => 'time',
                        'args' => array(
                            // 'time: 2.157 ms',
                            $messages[3]['args'][0],
                        ),
                    ),
                    array(
                        'method' => 'log',
                        'args' => array(
                            'response headers',
                            $messages[4]['args'][1],
                        ),
                    ),
                    array(
                        'method' => 'log',
                        'args' => array(
                            'response body',
                            'Hello World',
                        ),
                    ),
                    array(
                        'method' => 'groupEnd',
                        'args' => array(),
                    ),
                );
                $this->assertSame($expect, $this->helper->deObjectifyData($messages));
            },
        ));
    }

    /**
     * Get ClientInterface implementation
     *
     * @param array $queue   mock resposne queue
     * @param array $options listener options
     *
     * @return ClientInterface
     */
    public function getClient($queue = array(), $options = array())
    {
        $client = new Client([
            'allow_redirects' => true,
            'cookies' => true,
            'handler' => MockHandler::createWithMiddleware($queue),
            'verify' => false,
        ]);
        if (!($client instanceof HttpClient)) {
            $this->markTestSkipped('This version of Guzzle client does not implement ClientInterface');
        }
        $options = \array_merge(array(
            'inclRequestBody' => true,
            'inclResponseBody' => true,
        ), $options);
        $client = new HttpClient($client, null, $options);
        return $client;
    }
}
