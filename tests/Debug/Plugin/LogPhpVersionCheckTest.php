<?php

namespace bdk\Test\Debug\Plugin;

use bdk\Debug\Plugin\LogPhpVersionCheck;
use bdk\Test\Debug\DebugTestFramework;
use bdk\Utility\Reflection;

/**
 * PHPUnit tests for LogPhp plugin
 *
 * @covers \bdk\Debug\Plugin\LogPhpVersionCheck
 *
 * @phpcs:disable SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys.IncorrectKeyOrder
 */
class LogPhpVersionCheckTest extends DebugTestFramework
{
    public static function setUpBeforeClass(): void
    {
        // clear the cache for coverage
        \bdk\Debug::getInstance()->getCache()->clear();
        parent::setUpBeforeClass();
    }

    /**
     * @dataProvider providerVersions
     */
    public function testVersions($version, array $expectedLogEntries)
    {
        Reflection::propSet('bdk\Debug\Plugin\LogPhpVersionCheck', 'phpVersion', $version);
        $debug = $this->debug->getChannel('php', array(
            'channelIcon' => ':php:',
            'channelName' => 'php',
            'channelSort' => 10,
            'nested' => false,
        ));
        $plugin = new LogPhpVersionCheck($debug);
        $plugin->log();
        $actualLogEntries = \array_merge(
            $this->getLogEntries(null, 'alerts'),
            $this->getLogEntries()
        );
        // \bdk\Debug::varDump('expectedLogEntries', $expectedLogEntries);
        // \bdk\Debug::varDump('actualLogEntries', $actualLogEntries);
        $this->assertLogEntries($expectedLogEntries, $actualLogEntries);
    }

    /**
     * Data provider for testVersions
     */
    public static function providerVersions()
    {
        return array(
            'unknown' => array(
                'version' => '8.8.8',
                'expectedLogEntries' => [
                    array(
                        'method' => 'warn',
                        'args' => ['Version 8.8.8 not found in PHP version history'],
                        'meta' => array(
                            'channel' => 'php',
                            'uncollapse' => true,
                        ),
                    ),
                ],
            ),
            'supportEndingSoon' => array(
                'version' => '8.2.35',
                'expectedLogEntries' => [
                    array(
                        'method' => 'info',
                        'args' => ['PHP support for 8.2 will end on Dec 31, 2026'],
                        'meta' => array(
                            'channel' => 'php',
                        ),
                    ),
                    array(
                        'method' => 'info',
                        'args' => ['Newer PHP versions are available: 8.3, 8.4, and 8.5'],
                        'meta' => array(
                            'channel' => 'php',
                        ),
                    ),
                ],
            ),
            'unsupported' => array(
                'version' => '7.4.0',
                'expectedLogEntries' => [
                    array(
                        'method' => 'alert',
                        'args' => ['PHP support for 7.4 ended Nov 28, 2022.  Time to upgrade.'],
                        'meta' => array(
                            'channel' => 'php',
                            'dismissible' => false,
                            'level' => 'error',
                        ),
                    ),
                    array(
                        'method' => 'info',
                        'args' => ['Consider upgrading to a supported PHP version: 8.2, 8.3, 8.4, or 8.5'],
                        'meta' => array(
                            'channel' => 'php',
                        ),
                    ),
                ],
            ),
            'nonSecurityPatchesAvail' => array(
                // security tag removed from 8.4.27 release for testing
                'version' => '8.4.26',
                'expectedLogEntries' => [
                    array(
                        'method' => 'info',
                        'args' => ['8.4.27 is available (released Oct 21, 2026).'],
                        'meta' => array(
                            'channel' => 'php',
                        ),
                    ),
                    array(
                        'method' => 'info',
                        'args' => ['Newer PHP version is available: 8.5'],
                        'meta' => array(
                            'channel' => 'php',
                        ),
                    ),
                ],
            ),
            'hasNewer' => array(
                'version' => '8.3.30',
                'expectedLogEntries' => [
                    array(
                        'method' => 'warn',
                        'args' => ['Update to 8.3.36 (released Oct 21, 2026) to receive 5 security patches.'],
                        'meta' => array(
                            'channel' => 'php',
                            'uncollapse' => true,
                        ),
                    ),
                    array(
                        'method' => 'info',
                        'args' => ['Newer PHP versions are available: 8.4 and 8.5'],
                        'meta' => array(
                            'channel' => 'php',
                        ),
                    ),
                ],
            ),
        );
    }
}
