<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2026 Brad Kent
 * @since     3.6
 */

namespace bdk\Utility;

use DateTime;

/**
 * Check for newer PHP version and critical updates
 */
class PhpVersionCheck
{
    private static $urlActive = 'https://www.php.net/releases/active.php';

    private static $urlVersion = 'https://www.php.net/releases/?json&version={version}&max=1000';

    private static $activeVersions = array();

    private static $versionInfo = array();

    private static $versionParsed = array();

    /** @var string */
    private static $versionMin = null;

    /** @var string */
    private static $versionMax = null;

    private static $dateSupportEnd = array(
        '5.4' => '2015-09-03',
        '5.5' => '2016-07-10',
        '5.6' => '2018-12-31',
        '7.0' => '2019-01-10',
        '7.1' => '2019-12-01',
        '7.2' => '2020-11-30',
        '7.3' => '2021-12-06',
        '7.4' => '2022-11-28',
        '8.0' => '2023-11-26',
        '8.1' => '2025-12-31',
        '8.2' => '2026-12-31',
        '8.3' => '2027-12-31',
        '8.4' => '2028-12-31',
        '8.5' => '2029-12-31',
        '8.6' => '2030-12-31',
    );

    /**
     * Check if version is still supported, if newer versions exist, etc
     *
     * Notice:  Response should be cached
     *
     * @param string $version (optional) PHP version to check.  Uses current version if not specified
     *
     * @return array
     */
    public static function check($version = null)
    {
        if ($version === null) {
            $version = PHP_VERSION;
        }

        self::$activeVersions = self::getActive();
        self::$versionParsed = static::parseVersion($version);
        self::$versionInfo = array(
            'newerVersions' => array(),
            'queriedVersion' => \array_merge(
                self::buildVersionInfo(array(
                    'date' => null,
                    'majorMinor' => self::$versionParsed['majorMinor'],
                    'version' => self::$versionParsed['version'],
                )),
                array(
                    'availablePatches' => array(),
                    'versionParsed' => self::$versionParsed,
                )
            ),
        );
        self::$versionMin = self::$versionParsed['version'];
        self::$versionMax = \end(self::$activeVersions)['version'];

        return self::walkVersions();
    }

    /**
     * Parse version into major, minor, patch
     *
     * @param string $version Version string
     *
     * @return array
     */
    public static function parseVersion($version)
    {
        $exploded = \array_replace(['0', '0', '0', null], \explode('.', $version, 3));
        list($major, $minor, $patch, $extra) = $exploded;
        $regex = '/^(?<patch>\d+)(?<extra>[\D]+.+)$/';
        if (\preg_match($regex, $patch, $matches)) {
            $patch = $matches['patch'];
            $extra = $matches['extra'];
        }
        return array(
            'extra' => $extra ? \ltrim($extra, '-') : null, // ie. -dev, -alpha1, -beta1, -RC1
            'major' => (int) $major,
            'majorMinor' => $major . '.' . $minor,
            'minor' => (int) $minor,
            'patch' => (int) $patch,
            'version' => \implode('.', [$major, $minor, $patch]) . $extra,
        );
    }

    /**
     * Build Version info
     *
     * @param array $info Version info from php's json
     *
     * @return array
     */
    private static function buildVersionInfo(array $info)
    {
        $majorMinor = $info['majorMinor'];
        $supportEnd = isset(self::$dateSupportEnd[$majorMinor])
            ? self::$dateSupportEnd[$majorMinor]
            : null;
        return array(
            'date' => $info['date']
                ? (new DateTime($info['date']))->format('Y-m-d')
                : null,
            'supported' => isset(self::$activeVersions[$majorMinor]),
            'supportEnd' => $supportEnd,
            'timeSpan' => $supportEnd
                ? \strtotime($supportEnd) - \strtotime('now')
                : null,
            'version' => $info['version'],
        );
    }

    /**
     * Retrieve active/supported PHP versions from php.net
     *
     * @return array
     */
    private static function getActive()
    {
        $json = \file_get_contents(self::$urlActive);
        $data = \json_decode($json, true);
        $return = array();
        foreach ($data as $releasesPerMajor) {
            foreach ($releasesPerMajor as $minor => $releaseInfo) {
                // minor: (ie 8.5)
                $return[$minor] = array(
                    'date' => (new DateTime($releaseInfo['date']))->format('Y-m-d'),
                    'version' => $releaseInfo['version'],
                );
            }
        }
        return $return;
    }

    /**
     * Compare given version info against our version
     *
     * @param array $info Version info from php's json
     *
     * @return void
     */
    private static function testVersion(array $info)
    {
        $version = $info['version'];
        if (empty(self::$dateSupportEnd[$info['majorMinor']])) {
            $dateTimeRelease = new DateTime($info['date']);
            $dateTimeSupportEnd = (new DateTime($dateTimeRelease->format('Y') . '-12-31'))->modify('+4 year');
            static::$dateSupportEnd[$info['majorMinor']] = $dateTimeSupportEnd->format('Y-m-d');
        }
        if ($version === self::$versionMin) {
            self::$versionInfo['queriedVersion'] = \array_merge(
                self::buildVersionInfo($info),
                array(
                    'availablePatches' => array(),
                    'versionParsed' => self::$versionParsed,
                )
            );
            \ksort(self::$versionInfo['queriedVersion']);
        } elseif (self::$versionInfo['queriedVersion']['date'] !== null && $info['majorMinor'] === self::$versionParsed['majorMinor']) {
            // we found our version and this is a newer patch release
            $isSecurityRelease = isset($info['tags']) && \in_array('security', $info['tags'], true);
            self::$versionInfo['queriedVersion']['availablePatches'][$version] = array(
                'date' => (new DateTime($info['date']))->format('Y-m-d'),
                'security' => $isSecurityRelease,
            );
        } elseif (\strnatcmp($info['majorMinor'], self::$versionParsed['majorMinor']) > 0) {
            self::$versionInfo['newerVersions'][$info['majorMinor']] = self::buildVersionInfo($info);
        }
    }

    /**
     * Get version info from php.net
     *
     * @return array
     */
    private static function walkVersions()
    {
        $majorMin = self::$versionParsed['major'];
        list($majorMax) = \explode('.', self::$versionMax);
        for ($major = $majorMin; $major <= $majorMax; $major++) {
            if ((int) $major === 6) {
                continue;
            }
            $urlVersion = \bdk\Utility\StringUtil::interpolate(self::$urlVersion, array(
                'version' => $major,
            ));
            $json = \file_get_contents($urlVersion);
            $data = \json_decode($json, true);
            \ksort($data, SORT_NATURAL);
            foreach ($data as $version => $info) {
                $versionParsed = self::parseVersion($version);
                $info['version'] = $version;
                $info['majorMinor'] = $versionParsed['majorMinor'];
                self::testVersion($info);
            }
        }
        \ksort(self::$versionInfo);
        return self::$versionInfo;
    }
}
