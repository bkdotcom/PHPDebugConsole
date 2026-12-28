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
use bdk\Debug\Plugin\LogPhp;
use bdk\Utility\PhpVersionCheck;
use DateTime;

/**
 * Check if PHP version is up to date
 */
class LogPhpVersionCheck
{
    /** @var int timestamp when cache expires */
    private $cacheExpires;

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
        $this->setVersionLogEntries();
        foreach ($this->logEntries as $entry) {
            $entry = \array_replace(['log', [], []], $entry);
            $meta = $this->debug->meta($entry[2]);
            $args = \array_merge($entry[1], [$meta]);
            foreach ($args as $i => $arg) {
                if (\is_string($arg) && \strpos($arg, '{relTime}') !== false) {
                    $tsDiff = $this->cacheExpires - \time();
                    $args[$i] = \str_replace('{relTime}', $this->relTime($tsDiff), $arg);
                }
            }
            \call_user_func_array([$this->debug, $entry[0]], $args);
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

    /**
     * Check if the PHP version is supported
     *
     * @return void
     */
    private function checkSupported()
    {
        $queriedVersion = $this->versionInfo['queriedVersion'];
        if ($queriedVersion['supported'] || !$queriedVersion['supportEnd']) {
            return;
        }
        $this->logEntries[] = [
            'alert',
            [$this->debug->i18n->trans('php.version.support-ended', array(
                'majorMinor' => $queriedVersion['versionParsed']['majorMinor'],
                'supportEnd' => new DateTime($queriedVersion['supportEnd']),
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
        $queriedVersion = $this->versionInfo['queriedVersion'];
        $year = 3600 * 24 * 365;
        $timeSpan = $queriedVersion['timeSpan'];

        if ($timeSpan === null || $timeSpan < 0 || $timeSpan > $year) {
            return;
        }
        $this->logEntries[] = [
            'info',
            [$this->debug->i18n->trans('php.version.support-ending-soon', array(
                'majorMinor' => $queriedVersion['versionParsed']['majorMinor'],
                'supportEnd' => new DateTime($queriedVersion['supportEnd']),
            ))],
        ];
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
     * Check if most current version
     *
     * @return void
     */
    private function checkUpToDate()
    {
        $isUpToDate = empty($this->versionInfo['queriedVersion']['availablePatches'])
            && empty($this->versionInfo['newerVersions']);
        $isKnown = $this->versionInfo['queriedVersion']['date'] !== null;
        if ($isUpToDate && $isKnown) {
            $this->logEntries[] = [
                'info',
                [
                    $this->debug->i18n->trans('php.version.up-to-date'),
                    $this->debug->i18n->trans('php.version.next-check'),
                ],
                array(
                    'addQuotes' => false,
                    'glue' => '  ',
                ),
            ];
        }
    }

    /**
     * Get relative time in minutes, hours, or days
     *
     * @param int $seconds Time interval (in seconds)
     *
     * @return string
     */
    private function relTime($seconds)
    {
        $minutes = \round($seconds / 60);
        if ($minutes < 60) {
            return $this->debug->i18n->trans('relTime.minutes', array('minutes' => $minutes));
        }
        $hours = \round($seconds / 3600);
        if ($hours < 24) {
            return $this->debug->i18n->trans('relTime.hours', array('hours' => $hours));
        }
        $days = \round($seconds / 3600 / 24);
        return $this->debug->i18n->trans('relTime.days', array('days' => $days));
    }

    /**
     * Return logEntries
     *
     * @return void
     */
    private function setVersionLogEntries()
    {
        $cache = $this->debug->getCache();
        $cacheKey = 'phpVersion_' . LogPhp::$phpVersion . '_LogEntries_' . $this->debug->i18n->getLocale();
        if ($cache->has($cacheKey)) {
            $cached = $cache->get($cacheKey);
            $this->cacheExpires = $cached['cacheExpires'];
            $this->logEntries = $cached['logEntries'];
            return;
        }
        $versionCheck = new PhpVersionCheck();
        $this->versionInfo = $versionCheck->check(LogPhp::$phpVersion);

        $ttl = 3600 * 24 * 7;
        $this->cacheExpires = \time() + $ttl;
        $this->logEntries = [];
        $this->checkUnknown();
        $this->checkUpToDate();
        $this->checkSupported();
        $this->checkSupportEndingSoon();
        $this->checkPatches();
        $this->checkNewerVersions();

        $cache->set($cacheKey, array(
            'cacheExpires' => $this->cacheExpires,
            'logEntries' => $this->logEntries,
        ), $ttl);
    }
}
