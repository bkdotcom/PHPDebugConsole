<?php

namespace bdk\Test\Utility;

use bdk\PhpUnitPolyfill\AssertionTrait;
use bdk\PhpUnitPolyfill\ExpectExceptionTrait;
use bdk\Utility\PhpVersionCheck;
use PHPUnit\Framework\TestCase;

/**
 * PHPUnit tests for Utility class
 *
 * @covers \bdk\Utility\PhpVersionCheck
 */
class PhpVersionCheckTest extends TestCase
{
    use AssertionTrait;
    use ExpectExceptionTrait;

    /**
     * @dataProvider providerCheck
     */
    public function testCheck($version, $expect)
    {
        $result = PhpVersionCheck::check($version);
        if (\is_callable($expect)) {
            $expect($result);
            return;
        }
        /*
        if ($version === null) {
            // redo expect.. time has passed since the provider was called, so we need to re-run the check to get the current expected value
            $expect = PhpVersionCheck::check(PHP_VERSION);
        }
        */
        if (\is_int($expect['queriedVersion']['timeSpan'])) {
            $inRange = $result['queriedVersion']['timeSpan'] >= $expect['queriedVersion']['timeSpan'] - 2 && $result['queriedVersion']['timeSpan'] <= $expect['queriedVersion']['timeSpan'];
            self::assertTrue(
                $inRange,
                'queriedVersion timeSpan out of expected range.  '
                . 'expected: ' . $expect['queriedVersion']['timeSpan'] . ', '
                . 'actual: ' . $result['queriedVersion']['timeSpan']
            );
            unset($result['queriedVersion']['timeSpan'], $expect['queriedVersion']['timeSpan']);
        }
        foreach ($expect['newerVersions'] as $version => $info) {
            if (\is_int($info['timeSpan'])) {
                $inRange = $result['newerVersions'][$version]['timeSpan'] >= $info['timeSpan'] - 2 && $result['newerVersions'][$version]['timeSpan'] <= $info['timeSpan'];
                self::assertTrue(
                    $inRange,
                    'newerversion ' . $version . ' timeSpan out of expected range.  '
                    . 'expected: ' . $info['timeSpan'] . ', '
                    . 'actual: ' . $result['newerVersions'][$version]['timeSpan']
                );
                unset($result['newerVersions'][$version]['timeSpan'], $expect['newerVersions'][$version]['timeSpan']);
            }
        }
        // \bdk\Debug::varDump('expect', $version, $expect);
        self::assertSame($expect, $result);
    }

    /**
     * @dataProvider providerParseVersion
     */
    public function testParseVersion($version, $expect)
    {
        $result = PhpVersionCheck::parseVersion($version);
        self::assertSame($expect, $result);
    }

    public static function providerCheck()
    {
        return array(
            'null' => [null, PhpVersionCheck::check(PHP_VERSION)],
            'unknown' => ['5.7', static function (array $result) {
                self::assertArrayHasKey('newerVersions', $result);
                self::assertArrayHasKey('queriedVersion', $result);
                $newerVersions = ['7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5'];
                self::assertSame($newerVersions, \array_keys($result['newerVersions']));
                foreach ($newerVersions as $version) {
                    self::assertArrayHasKey('date', $result['newerVersions'][$version]);
                    self::assertArrayHasKey('supported', $result['newerVersions'][$version]);
                    self::assertArrayHasKey('supportEnd', $result['newerVersions'][$version]);
                    self::assertArrayHasKey('timeSpan', $result['newerVersions'][$version]);
                    self::assertArrayHasKey('version', $result['newerVersions'][$version]);
                }
                self::assertSame(array(
                    'date' => null,
                    'supported' => false,
                    'supportEnd' => null,
                    'timeSpan' => null,
                    'version' => '5.7.0',
                    'availablePatches' => array(),
                    'versionParsed' => array(
                        'extra' => null,
                        'major' => 5,
                        'majorMinor' => '5.7',
                        'minor' => 7,
                        'patch' => 0,
                        'version' => '5.7.0',
                    )
                ), $result['queriedVersion']);
                // \bdk\Debug::varDump($result);
                // self::assertArrayHasKey('activeVersions', $result);
                // self::assertArrayHasKey('versionInfo', $result);
            }],
            '8.5.10' => ['8.5.10', static function (array $result) {
                self::assertArrayHasKey('newerVersions', $result);
                self::assertArrayHasKey('queriedVersion', $result);
                self::assertSame(array(), $result['newerVersions']);
                self::assertSame(array(
                    'availablePatches' => array(
                        '8.5.11' => array(
                            'date' => '2026-09-24',
                            'security' => true,
                        ),
                        '8.5.12' => array(
                            'date' => '2026-10-21',
                            'security' => true,
                        ),
                    ),
                    'date' => '2026-08-27',
                    'supportEnd' => '2029-12-31',
                    'supported' => true,
                    'timeSpan' => \strtotime('2029-12-31') - \strtotime('now'),
                    'version' => '8.5.10',
                    'versionParsed' => array(
                        'extra' => null,
                        'major' => 8,
                        'majorMinor' => '8.5',
                        'minor' => 5,
                        'patch' => 10,
                        'version' => '8.5.10',
                    )
                ), $result['queriedVersion']);
            }],
        );
    }

    public static function providerParseVersion()
    {
        return [
            [
                '7.3.33-42+debsuryorg13.1+1',
                array(
                    'extra' => '42+debsuryorg13.1+1',
                    'major' => 7,
                    'majorMinor' => '7.3',
                    'minor' => 3,
                    'patch' => 33,
                    'version' => '7.3.33-42+debsuryorg13.1+1',
                ),
            ],
        ];
    }
}
