<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.6
 */

namespace bdk\Debug\Plugin;

use bdk\Debug;
use bdk\Utility\PhpVersionCheck;
use DateTime;

/**
 * Check if PHP version is up to date
 */
class LogPhpVersionCheck
{
    /** @var Debug */
    private $debug;

    /** @var array<string,mixed> */
    private $detectFilesFalseMeta = array(
        'file' => null,
        'line' => null,
    );

    /** @var list<array{0:string,1:list<mixed>,2:array<string,mixed>}> */
    private $logEntries = array();

    /** @var array<string,mixed> */
    private $versionInfo = array();

    /** @var string */
    private static $phpVersion = PHP_VERSION; // allows for testing with different versions

    /** @var DateTime|null */
    private $dateTimeSupportEnd;

    /**
     * Constructor
     *
     * @param Debug $debug Debug instance
     */
    public function __construct(Debug $debug)
    {
        $this->debug = $debug;
    }

    /**
     * Log PHP version check results
     *
     * @return void
     */
    public function log()
    {
        $logEntries = $this->getVersionLogEntries();
        foreach ($logEntries as $entry) {
            $entry = \array_replace(['log', [], []], $entry);
            $meta = $this->debug->meta($entry[2]);
            $args = \array_merge($entry[1], [$meta]);
            \call_user_func_array([$this->debug, $entry[0]], $args);
        }
    }

    /**
     * Return logEntries
     *
     * @return list<array{0:string,1:list<mixed>,2:array<string,mixed>}>
     */
    private function getVersionLogEntries()
    {
        $cache = $this->debug->getCache();
        $cacheKey = 'phpVersion_' . static::$phpVersion . '_LogEntries';
        if ($cache->has($cacheKey)) {
            return $cache->get($cacheKey);
        }
        $versionCheck = new PhpVersionCheck();
        $this->versionInfo = $versionCheck->check(static::$phpVersion);
        $this->dateTimeSupportEnd = $this->versionInfo['queriedVersion']['supportEnd']
            ? new DateTime($this->versionInfo['queriedVersion']['supportEnd'])
            : null;

        $this->logEntries = [];
        $this->checkUnknown();
        $this->checkSupported();
        $this->checkSupportEndingSoon();
        $this->checkPatches();
        $this->checkNewerVersions();

        $cache->set($cacheKey, $this->logEntries, 3600 * 24 * 7);
        return $this->logEntries;
    }

    /**
     * Check if version is found in official php version history
     *
     * @return void
     */
    private function checkUnknown()
    {
        $queriedVersion = $this->versionInfo['queriedVersion'];
        if ($queriedVersion['date'] === null) {
            $this->logEntries[] = array(
                'warn',
                [$this->debug->i18n->trans('php.version.not-found', array(
                    'version' => $queriedVersion['version'],
                ))],
                $this->detectFilesFalseMeta,
            );
        }
    }

    /**
     * Check for new major/minor versions
     *
     * @return void
     */
    private function checkNewerVersions()
    {
        $newerSupportedVersions = \array_filter($this->versionInfo['newerVersions'], static function ($info) {
            return $info['supported'];
        });
        if (empty($newerSupportedVersions)) {
            return;
        }
        $msg = $this->versionInfo['queriedVersion']['supported']
            ? $this->debug->i18n->trans('php.version.newer-available', array(
                'count' => \count($newerSupportedVersions),
                'versions' => $this->debug->arrayUtil->formatList(\array_keys($newerSupportedVersions), $this->debug->i18n->getLocale()),
            ))
            : $this->debug->i18n->trans('php.version.upgrade-to-supported', array(
                'versions' => $this->debug->arrayUtil->formatList(\array_keys($newerSupportedVersions), $this->debug->i18n->getLocale(), 'or'),
            ));
        $this->logEntries[] = [
            'info',
            [$msg],
        ];
    }

    /**
     * Check if the PHP version is supported
     *
     * @return void
     */
    private function checkSupported()
    {
        $queriedVersion = $this->versionInfo['queriedVersion'];
        if ($queriedVersion['supported'] || !$this->dateTimeSupportEnd) {
            return;
        }
        $this->logEntries[] = [
            'alert',
            [$this->debug->i18n->trans('php.version.support-ended', array(
                'majorMinor' => $queriedVersion['versionParsed']['majorMinor'],
                'supportEnd' => $this->dateTimeSupportEnd,
            ))],
        ];
    }

    /**
     * Check if PHP support ending soon
     *
     * @return void
     */
    private function checkSupportEndingSoon()
    {
        $year = 3600 * 24 * 365;
        $timeSpan = $this->versionInfo['queriedVersion']['timeSpan'];

        if ($timeSpan === null || $timeSpan < 0 || $timeSpan > $year) {
            return;
        }
        $this->logEntries[] = [
            'info',
            [$this->debug->i18n->trans('php.version.support-ending-soon', array(
                'majorMinor' => $this->versionInfo['queriedVersion']['versionParsed']['majorMinor'],
                'supportEnd' => $this->dateTimeSupportEnd,
            ))],
        ];
    }

    /**
     * Check if there are available patches for the PHP version
     *
     * @return void
     */
    private function checkPatches()
    {
        $queriedVersion = $this->versionInfo['queriedVersion'];

        if (!$queriedVersion['supported'] || empty($queriedVersion['availablePatches'])) {
            // only show patches if version is supported
            return;
        }

        $securityPatches = \array_filter($queriedVersion['availablePatches'], static function ($patch) {
            return $patch['security'];
        });

        $latestInfo = \end($queriedVersion['availablePatches']);
        $values = array(
            'releaseDate' => new DateTime($latestInfo['date']),
            'securityCount' => \count($securityPatches),
            'version' => \key($queriedVersion['availablePatches']),
        );

        if (\count($securityPatches) > 0) {
            $this->logEntries[] = [
                'warn',
                [$this->debug->i18n->trans('php.version.patches-available-security', $values)],
                $this->detectFilesFalseMeta,
            ];
            return;
        }
        $this->logEntries[] = [
            'info',
            [$this->debug->i18n->trans('php.version.patches-available', $values)],
        ];
    }
}
