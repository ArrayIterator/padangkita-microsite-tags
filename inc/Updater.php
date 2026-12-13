<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use stdClass;
use Throwable;

final class Updater
{
    public const RELEASE_URL = 'https://api.github.com/repos/ArrayIterator/padangkita-microsite-tags/releases/latest';
    public const REPO_URL = 'https://github.com/ArrayIterator/padangkita-microsite-tags';
    private const TRANSIENT = 'pkmt_update_release';

    public static function clearCache(): void
    {
        delete_site_transient(self::TRANSIENT);
    }

    public static function parseRelease(array $release): ?array
    {
        $tag = (string)($release['tag_name'] ?? '');
        $version = ltrim(trim($tag), 'vV');
        if ($version === '' || preg_match('/^\d+\.\d+\.\d+/', $version) !== 1) {
            return null;
        }
        $package = '';
        $fallback = '';
        foreach (($release['assets'] ?? []) as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = (string)($asset['name'] ?? '');
            $url = (string)($asset['browser_download_url'] ?? '');
            if ($url === '' || !str_ends_with(strtolower($name), '.zip')) {
                continue;
            }
            if (str_starts_with($name, 'padangkita-microsite-tags-')) {
                $package = $url;
                break;
            }
            $fallback = $fallback !== '' ? $fallback : $url;
        }
        $package = $package !== '' ? $package : $fallback;
        if ($package === '') {
            return null;
        }
        return [
            'version' => $version,
            'package' => $package,
            'url' => (string)($release['html_url'] ?? self::REPO_URL),
            'body' => (string)($release['body'] ?? ''),
        ];
    }

    public static function isNewer(string $current, string $remote): bool
    {
        return version_compare($current, $remote, '<');
    }

    private static function latestRelease(): ?array
    {
        try {
            return self::latestReleaseInner();
        } catch (Throwable $error) {
            Frontend::logError('update check', $error);
            return null;
        }
    }

    private static function latestReleaseInner(): ?array
    {
        $cached = get_site_transient(self::TRANSIENT);
        if (is_array($cached) && isset($cached['time']) && time() - (int)$cached['time'] < 15 * MINUTE_IN_SECONDS) {
            return is_array($cached['release'] ?? null) ? $cached['release'] : null;
        }
        $response = wp_remote_get(self::RELEASE_URL, [
            'timeout' => 5,
            'headers' => [
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'padangkita-microsite-tags/' . PKMT_VERSION,
            ],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            set_site_transient(self::TRANSIENT, ['time' => time(), 'release' => null], 15 * MINUTE_IN_SECONDS);
            return null;
        }
        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        $release = is_array($decoded) ? self::parseRelease($decoded) : null;
        set_site_transient(self::TRANSIENT, ['time' => time(), 'release' => $release], 15 * MINUTE_IN_SECONDS);
        return $release;
    }

    public static function checkForUpdates(mixed $transient): mixed
    {
        if (!is_object($transient)) {
            return $transient;
        }
        $basename = plugin_basename(PKMT_FILE);
        if (is_array($transient->response ?? null)) {
            unset($transient->response[$basename]);
        }
        if (is_array($transient->no_update ?? null)) {
            unset($transient->no_update[$basename]);
        }
        if (empty($transient->checked)) {
            return $transient;
        }
        $installed = PKMT_VERSION;
        $checked = is_array($transient->checked) ? (string)($transient->checked[$basename] ?? '') : '';
        if ($checked !== '' && version_compare($checked, $installed, '>')) {
            $installed = $checked;
        }
        $release = self::latestRelease();
        if (!$release || !self::isNewer($installed, $release['version'])) {
            $noUpdate = new stdClass();
            $noUpdate->id = self::REPO_URL;
            $noUpdate->slug = 'padangkita-microsite-tags';
            $noUpdate->plugin = $basename;
            $noUpdate->new_version = $installed;
            $noUpdate->url = self::REPO_URL;
            $noUpdate->package = '';
            if (!is_array($transient->no_update ?? null)) {
                $transient->no_update = [];
            }
            $transient->no_update[$basename] = $noUpdate;
            return $transient;
        }
        $update = new stdClass();
        $update->id = self::REPO_URL;
        $update->slug = 'padangkita-microsite-tags';
        $update->plugin = $basename;
        $update->version = $installed;
        $update->new_version = $release['version'];
        $update->url = $release['url'];
        $update->package = $release['package'];
        $update->requires = '6.5';
        $update->requires_php = '8.3';
        $update->tested = function_exists('get_bloginfo') ? (string)get_bloginfo('version') : '6.8';
        if (!is_array($transient->response ?? null)) {
            $transient->response = [];
        }
        $transient->response[$basename] = $update;
        return $transient;
    }

    public static function autoUpdate(mixed $update, mixed $item): mixed
    {
        try {
            $basename = plugin_basename(PKMT_FILE);
            $plugin = is_object($item) ? (string)($item->plugin ?? '') : '';
            if ($plugin !== $basename) {
                return $update;
            }
            return !empty(Plugin::settings()['auto_update']);
        } catch (Throwable $error) {
            Frontend::logError('auto update decision', $error);
            return $update;
        }
    }

    public static function pluginApi(mixed $result, mixed $action = null, mixed $args = null): mixed
    {
        if ($action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== 'padangkita-microsite-tags') {
            return $result;
        }
        $release = self::latestRelease();
        $info = new stdClass();
        $info->name = 'Custom Microsite Tags for Padangkita Theme';
        $info->slug = 'padangkita-microsite-tags';
        $info->version = $release['version'] ?? PKMT_VERSION;
        $info->author = '<a href="https://padangkita.com">Padangkita</a>';
        $info->homepage = self::REPO_URL;
        $info->requires = '6.5';
        $info->requires_php = '8.3';
        $info->tested = function_exists('get_bloginfo') ? (string)get_bloginfo('version') : '6.8';
        $info->download_link = $release['package'] ?? '';
        $info->sections = [
            'description' => '<p>Turns a tag archive into a microsite with a block template builder, without changing the tag URL.</p>',
            'changelog' => $release && $release['body'] !== ''
                ? '<pre>' . esc_html($release['body']) . '</pre>'
                : '<p>See the GitHub release notes.</p>',
        ];
        return $info;
    }
}
