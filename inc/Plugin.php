<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use Throwable;

final class Plugin
{
    public const OPTION = 'pkmt_settings';

    public static function boot(): void
    {
        add_action('init', [Blocks::class, 'register']);
        add_action('init', [self::class, 'loadTextDomain']);
        add_action('rest_api_init', [Blocks::class, 'registerRoutes']);
        add_action('rest_api_init', [Templates::class, 'registerRoutes']);
        add_action('rest_api_init', [Livescore::class, 'registerRoutes']);
        add_action('init', [Templates::class, 'maybeInstall']);
        add_action('init', [Livescore::class, 'ensureCron']);
        add_filter('cron_schedules', [Livescore::class, 'schedules']);
        add_action(Livescore::SYNC_HOOK, [Livescore::class, 'syncPublished']);
        add_action(Livescore::CLEANUP_HOOK, [Livescore::class, 'cleanup']);
        add_action('admin_init', [Templates::class, 'maybeInstall']);
        add_filter('template_include', [Frontend::class, 'templateInclude'], 99);
        add_filter('theme_page_templates', [Frontend::class, 'pageTemplates']);
        add_action('wp_enqueue_scripts', [Frontend::class, 'enqueue']);
        add_action('enqueue_block_assets', [Frontend::class, 'enqueueBlockAssets']);
        add_action('admin_menu', [Admin::class, 'menu']);
        add_action('admin_init', [Admin::class, 'handleActions']);
        add_action('admin_notices', [Admin::class, 'themeNotice']);
        add_action('admin_notices', [Admin::class, 'errorNotice']);
        add_action('admin_enqueue_scripts', [Admin::class, 'enqueueBuilder']);
        add_action('admin_enqueue_scripts', [Admin::class, 'enqueueAdmin']);
        add_action('save_post_post', [Blocks::class, 'invalidateCache']);
        add_action('deleted_post', [Blocks::class, 'invalidateCache']);
        add_action('set_object_terms', [Blocks::class, 'invalidateCache']);
        add_action('edited_post_tag', [Blocks::class, 'invalidateCache']);
        add_action('delete_post_tag', [Blocks::class, 'invalidateCache']);
        add_filter('body_class', [Frontend::class, 'bodyClass']);
        add_filter('pre_set_site_transient_update_plugins', [Updater::class, 'checkForUpdates']);
        add_filter('plugins_api', [Updater::class, 'pluginApi'], 10, 3);
        add_filter('auto_update_plugin', [Updater::class, 'autoUpdate'], 10, 2);
        add_filter('plugin_action_links_' . plugin_basename(PKMT_FILE), [Admin::class, 'actionLinks']);
    }

    public static function deactivate(): void
    {
        Livescore::clearCron();
    }

    public static function loadTextDomain(): void
    {
        load_plugin_textdomain(
            'padangkita-microsite-tags',
            false,
            dirname(plugin_basename(PKMT_FILE)) . '/languages'
        );
    }

    public static function isPadangkitaTheme(): bool
    {
        try {
            return get_template() === 'padangkita' || get_stylesheet() === 'padangkita';
        } catch (Throwable $error) {
            Frontend::logError('theme check', $error);
            return false;
        }
    }

    public static function settings(): array
    {
        $defaults = ['auto_update' => 1];
        try {
            $saved = get_option(self::OPTION, []);
        } catch (Throwable $error) {
            Frontend::logError('settings read', $error);
            return $defaults;
        }
        $saved = is_array($saved) ? $saved : [];
        return ['auto_update' => array_key_exists('auto_update', $saved)
            ? (empty($saved['auto_update']) ? 0 : 1) : 1];
    }

    public static function sanitizeTemplateSettings(array $raw): array
    {
        $mode = static fn (mixed $value): string =>
            in_array($value, ['default', 'custom', 'disabled'], true) ? $value : 'default';
        $scheme = in_array($raw['color_scheme'] ?? '', ['default', 'light', 'dark', 'custom'], true)
            ? $raw['color_scheme'] : 'default';
        $color = static function (mixed $value): string {
            $value = sanitize_hex_color(is_scalar($value) ? (string)$value : '');
            return $value ? $value : '';
        };
        $text = static fn (mixed $value): string => is_scalar($value) ? (string)$value : '';
        return [
            'header_mode' => $mode($raw['header_mode'] ?? 'default'),
            'footer_mode' => $mode($raw['footer_mode'] ?? 'default'),
            'drawer_mode' => $mode($raw['drawer_mode'] ?? 'default'),
            'color_scheme' => $scheme,
            'background' => $color($raw['background'] ?? ''),
            'accent' => $color($raw['accent'] ?? ''),
            'logo_url' => esc_url_raw($text($raw['logo_url'] ?? '')),
            'menu_id' => absint(is_scalar($raw['menu_id'] ?? null) ? $raw['menu_id'] : 0),
            'footer_tagline' => sanitize_text_field($text($raw['footer_tagline'] ?? '')),
        ];
    }

    public static function allowedBlockNames(): array
    {
        return [
            'padangkita/microsite-hero',
            'padangkita/microsite-article-list',
            'padangkita/microsite-ticker',
            'padangkita/microsite-disclaimer',
            'padangkita/microsite-livescore',
            'core/heading',
            'core/paragraph',
            'core/separator',
            'core/spacer',
            'core/group',
            'core/columns',
            'core/column',
            'core/image',
            'core/buttons',
            'core/button',
        ];
    }
}
