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

    private $activeVersions = array();

    private $versionInfo = array();

    private $versionParsed = array();

    /** @var string */
    private $versionMin = null;

    /** @var string */
    private $versionMax = null;

    private $dateSupportEnd = array(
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
    public function check($version = null)
    {
        if ($version === null) {
            $version = PHP_VERSION;
        }

        $this->activeVersions = $this->getActive();
        $this->versionParsed = $this->parseVersion($version);
        $this->versionInfo = array(
            'newerVersions' => array(),
            'queriedVersion' => \array_merge(
                $this->buildVersionInfo(array(
                    'date' => null,
                    'majorMinor' => $this->versionParsed['majorMinor'],
                    'version' => $this->versionParsed['version'],
                )),
                array(
                    'availablePatches' => array(),
                    'versionParsed' => $this->versionParsed,
                )
            ),
        );
        $this->versionMin = $this->versionParsed['version'];
        $this->versionMax = \end($this->activeVersions)['version'];

        return $this->walkVersions();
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
        $exploded = \array_replace(['0', '0', '0', null], \explode('.', $version));
        list($major, $minor, $patch, $extra) = $exploded;
        $regex = '/^(?<patch>\d+)(?<extra>.+)$/';
        if (\preg_match($regex, $patch, $matches)) {
            $patch = $matches['patch'];
            $extra = $matches['extra'];
        }
        return array(
            'extra' => $extra, // ie. -dev, -alpha1, -beta1, -RC1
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
    private function buildVersionInfo(array $info)
    {
        $majorMinor = $info['majorMinor'];
        $supportEnd = isset($this->dateSupportEnd[$majorMinor])
            ? $this->dateSupportEnd[$majorMinor]
            : null;
        return array(
            'date' => $info['date']
                ? (new DateTime($info['date']))->format('Y-m-d')
                : null,
            'supported' => isset($this->activeVersions[$majorMinor]),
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
    private function getActive()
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
    private function testVersion(array $info)
    {
        $version = $info['version'];
        if (empty($this->dateSupportEnd[$info['majorMinor']])) {
            $dateTimeRelease = new DateTime($info['date']);
            $dateTimeSupportEnd = (new DateTime($dateTimeRelease->format('Y') . '-12-31'))->modify('+4 year');
            $this->dateSupportEnd[$info['majorMinor']] = $dateTimeSupportEnd->format('Y-m-d');
        }
        if ($version === $this->versionMin) {
            $this->versionInfo['queriedVersion'] = \array_merge(
                $this->buildVersionInfo($info),
                array(
                    'availablePatches' => array(),
                    'versionParsed' => $this->versionParsed,
                )
            );
            \ksort($this->versionInfo['queriedVersion']);
        } elseif ($this->versionInfo['queriedVersion']['date'] !== null && $info['majorMinor'] === $this->versionParsed['majorMinor']) {
            // we found our version and this is a newer patch release
            $this->versionInfo['queriedVersion']['availablePatches'][$version] = array(
                'date' => (new DateTime($info['date']))->format('Y-m-d'),
                'security' => \in_array('security', $info['tags'], true),
            );
        } elseif (\strnatcmp($info['majorMinor'], $this->versionParsed['majorMinor']) > 0) {
            $this->versionInfo['newerVersions'][$info['majorMinor']] = $this->buildVersionInfo($info);
        }
    }

    /**
     * Get version info from php.net
     *
     * @return array
     */
    private function walkVersions()
    {
        $majorMin = $this->versionParsed['major'];
        list($majorMax) = \explode('.', $this->versionMax);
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
                $versionParsed = $this->parseVersion($version);
                $info['version'] = $version;
                $info['majorMinor'] = $versionParsed['majorMinor'];
                $this->testVersion($info);
            }
        }
        return $this->versionInfo;
    }
}
