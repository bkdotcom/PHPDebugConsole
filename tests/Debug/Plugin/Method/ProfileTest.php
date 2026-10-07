<?php

namespace bdk\Test\Debug\Plugin\Method;

use bdk\Debug\Abstraction\Abstraction;
use bdk\Debug\Abstraction\Type;
use bdk\Debug\LogEntry;
use bdk\PubSub\Event;
use bdk\Test\Debug\DebugTestFramework;
use bdk\Utility\FileStreamWrapper;

/**
 * PHPUnit tests for Debug::profile() method
 *
 * @covers \bdk\Debug\Dump\Html\Table
 * @covers \bdk\Debug\Plugin\Method\Profile
 * @covers \bdk\Utility\Profile
 */
class ProfileTest extends DebugTestFramework
{
    /**
     * @doesNotPerformAssertions
     */
    public function testBootstrap()
    {
        $this->debug->removePlugin($this->debug->getPlugin('methodProfile'));
        $this->debug->addPlugin(new \bdk\Debug\Plugin\Method\Profile(), 'methodProfile');
    }

    public function testOnCfgEnableProfiling()
    {
        $enableProfilingWas = $this->debug->setCfg('enableProfiling', false);
        $this->debug->setCfg('enableProfiling', true);
        $this->assertTrue($this->debug->getCfg('enableProfiling'));
        $this->debug->setCfg('enableProfiling', $enableProfilingWas);
    }

    public function testOnStreamWrap()
    {
        $filepath = TEST_DIR . '/Debug/Fixture/ProfileOnStreamWrap.php';
        $fileContentModified = '';
        $closure = static function (Event $event) use ($filepath, &$fileContentModified) {
            if ($event['filepath'] === $filepath) {
                $fileContentModified = $event['content'];
            }
        };
        $this->debug->eventManager->subscribe(FileStreamWrapper::EVENT_STREAM_WRAP, $closure);
        require $filepath;
        $this->debug->eventManager->unsubscribe(FileStreamWrapper::EVENT_STREAM_WRAP, $closure);

        self::assertStringContainsString('<?php declare(ticks=1);' . "\n\n//", $fileContentModified);
    }

    public function testProfile()
    {
        $this->debug->profile();
        $this->a();
        $this->debug->profileEnd();

        $this->testMethod(
            null,
            array(),
            array(
                'custom' => static function (LogEntry $logEntry) {
                    self::assertSame('profileEnd', $logEntry['method']);
                    $tableAbs = $logEntry['args'][0];
                    $rows = $tableAbs['rows'];
                    // \bdk\Debug::varDump('rows', $rows);
                    // $a = $rows['bdk\Test\Debug\Plugin\Method\ProfileTest::a'];
                    // $b = $rows['bdk\Test\Debug\Plugin\Method\ProfileTest::b'];
                    // $c = $rows['bdk\Test\Debug\Plugin\Method\ProfileTest::c'];
                    self::assertCount(3, $rows);
                    self::assertSame('Profile \'Profile 1\' Results', $tableAbs['caption']);
                    // test a
                    self::assertEquals(new Abstraction(Type::TYPE_IDENTIFIER, array(
                        'typeMore' => Type::TYPE_IDENTIFIER_METHOD,
                        'value' => 'bdk\Test\Debug\Plugin\Method\ProfileTest::a',
                    )), $rows[0][0]['value']);
                    self::assertSame(1, $rows[0][1]);
                    self::assertGreaterThanOrEqual(0.25 + 0.75 * 2, $rows[0][2]);
                    self::assertLessThan(0.0111, $rows[0][3]);
                    // test b
                    self::assertEquals(new Abstraction(Type::TYPE_IDENTIFIER, array(
                        'typeMore' => Type::TYPE_IDENTIFIER_METHOD,
                        'value' => 'bdk\Test\Debug\Plugin\Method\ProfileTest::b',
                    )), $rows[1][0]['value']);
                    self::assertSame(1, $rows[1][1]);
                    self::assertGreaterThanOrEqual(0.25 + 0.75 * 2, $rows[1][2]);
                    self::assertLessThanOrEqual(0.25 + 0.01, \round($rows[1][3], 2));
                    // test c
                    self::assertEquals(new Abstraction(Type::TYPE_IDENTIFIER, array(
                        'typeMore' => Type::TYPE_IDENTIFIER_METHOD,
                        'value' => 'bdk\Test\Debug\Plugin\Method\ProfileTest::c',
                    )), $rows[2][0]['value']);
                    self::assertSame(2, $rows[2][1]);
                    self::assertGreaterThanOrEqual(0.75 * 2, $rows[2][2]);
                    self::assertLessThanOrEqual(0.75 * 2 + 0.02, \round($rows[2][3], 2));
                    // meta
                    self::assertSame('Profile 1', $logEntry['meta']['name']);
                },
                'chromeLogger' => '[[{"bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::a":{"calls":1,"totalTime":%f,"ownTime":%f},"bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::b":{"calls":1,"totalTime":%f,"ownTime":%f},"bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::c":{"calls":2,"totalTime":%f,"ownTime":%f}}],null,"table"]',
                'firephp' => 'X-Wf-1-1-1-2: %d|[{"Label":"Profile \'Profile 1\' Results","Type":"TABLE"},[["","calls","totalTime","ownTime"],["bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::a",1,%f,%f],["bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::b",1,%f,%f],["bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::c",2,%f,%f]]]|',
                'html' => '<li class="m_profileEnd">
                    <table class="sortable table-bordered">
                    <caption>Profile ' . (PHP_VERSION_ID >= 80100 ? '&#039;Profile 1&#039;' : '\'Profile 1\'') . ' Results</caption>
                    <thead>
                        <tr>
                            <th class="t_string" scope="col"></th>
                            <th class="t_string" scope="col">calls</th>
                            <th class="t_string" scope="col">totalTime</th>
                            <th class="t_string" scope="col">ownTime</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th class="t_identifier t_key" data-type-more="method" scope="row"><span class="classname"><span class="namespace">bdk\Test\Debug\Plugin\Method\</span>ProfileTest</span><span class="t_operator">::</span><span class="t_name">a</span></th>
                            <td class="t_int">1</td>
                            <td class="t_float">%f</td>
                            <td class="t_float">%f</td>
                        </tr>
                        <tr>
                            <th class="t_identifier t_key" data-type-more="method" scope="row"><span class="classname"><span class="namespace">bdk\Test\Debug\Plugin\Method\</span>ProfileTest</span><span class="t_operator">::</span><span class="t_name">b</span></th>
                            <td class="t_int">1</td>
                            <td class="t_float">%f</td>
                            <td class="t_float">%f</td>
                        </tr>
                        <tr>
                            <th class="t_identifier t_key" data-type-more="method" scope="row"><span class="classname"><span class="namespace">bdk\Test\Debug\Plugin\Method\</span>ProfileTest</span><span class="t_operator">::</span><span class="t_name">c</span></th>
                            <td class="t_int">2</td>
                            <td class="t_float">%f</td>
                            <td class="t_float">%f</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td class="t_float">%f</td>
                        </tr>
                    </tfoot>
                    </table>
                    </li>',
                'script' => 'console.log("%%cProfile \'Profile 1\' Results", "font-size:1.20em; font-weight:bold;")' . "\n"
                    . 'console.table({"bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::a":{"calls":1,"totalTime":%f,"ownTime":%f},"bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::b":{"calls":1,"totalTime":%f,"ownTime":%f},"bdk\\\Test\\\Debug\\\Plugin\\\Method\\\ProfileTest::c":{"calls":2,"totalTime":%f,"ownTime":%f}});',
                'text' => 'Profile \'Profile 1\' Results
                    ---------------------------
                    array(
                    [bdk\Test\Debug\Plugin\Method\ProfileTest::a] => array(
                        [calls] => 1
                        [totalTime] => %f
                        [ownTime] => %f
                    )
                    [bdk\Test\Debug\Plugin\Method\ProfileTest::b] => array(
                        [calls] => 1
                        [totalTime] => %f
                        [ownTime] => %f
                    )
                    [bdk\Test\Debug\Plugin\Method\ProfileTest::c] => array(
                        [calls] => 2
                        [totalTime] => %f
                        [ownTime] => %f
                    )
                )',
            )
        );
    }

    public function testRestart()
    {
        if (PHP_VERSION_ID < 70000) {
            self::markTestSkipped('not sure what\'s going on with PHP < v7');
        }
        $this->debug->profile('restart');
        $this->debug->profile('restart');
        $this->debug->profileEnd();
        $this->assertSame(array(
            array(
                'method' => 'profile',
                'args' => array(
                    'Profile \'restart\' started',
                ),
                'meta' => array(
                    'name' => 'restart',
                ),
            ),
            array(
                'method' => 'profile',
                'args' => array(
                    'Profile \'restart\' restarted',
                ),
                'meta' => array(
                    'name' => 'restart',
                ),
            ),
            array(
                'method' => 'log',
                'args' => array(
                    'Profile \'restart\' Results',
                    'no data',
                ),
                'meta' => array(
                    'name' => 'restart',
                ),
            ),
        ), $this->helper->deObjectifyData($this->debug->data->get('log')));
    }

    public function testCollectFalse()
    {
        $this->debug->setCfg('collect', false);
        $this->testMethod(
            'profile',
            array(),
            array(
                'notLogged' => true,
                'return' => $this->debug,
            )
        );
    }

    public function testEnabledFalse()
    {
        $enableProfilingWas = $this->debug->setCfg('enableProfiling', false);
        $line = __LINE__ + 1;
        $this->debug->profile();
        $this->debug->setCfg('enableProfiling', $enableProfilingWas);
        $this->assertSame(array(
            'method' => 'profile',
            'args' => array(
                'Profile: Unable to start - enableProfiling opt not set.  ' . __FILE__ . ' on line ' . $line . '.',
            ),
            'meta' => array(),
        ), $this->helper->logEntryToArray($this->debug->data->get('log/__end__')));
    }

    private function a()
    {
        $this->b();
    }

    private function b()
    {
        $this->c();
        \usleep(1000000 * .25);
        $this->c();
    }

    private function c()
    {
        \usleep(1000000 * .75);
    }

    private function d()
    {
        \usleep(1000000 * .33);
    }
}
