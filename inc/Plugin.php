<?php
declare(strict_types=1);

namespace Padangkita\MicrositeTags;

final class Plugin
{
    public const POST_TYPE = 'pkmt_template';
    public const TERM_META = 'pkmt_template_id';
    public const TAG_META = '_pkmt_tag_id';
    public const OPTION = 'pkmt_settings';

    public static function boot(): void
    {
        add_action('init', [self::class, 'registerPostType']);
        add_action('init', [Blocks::class, 'register']);
        add_action('init', [self::class, 'loadTextDomain']);
        add_action('rest_api_init', [Blocks::class, 'registerRoutes']);
        add_filter('template_include', [Frontend::class, 'templateInclude'], 99);
        add_action('wp_enqueue_scripts', [Frontend::class, 'enqueue']);
        add_action('enqueue_block_assets', [Frontend::class, 'enqueueBlockAssets']);
        add_filter('allowed_block_types_all', [self::class, 'allowedBlocks'], 10, 2);
        add_action('admin_menu', [Admin::class, 'menu']);
        add_action('admin_init', [Admin::class, 'handleActions']);
        add_action('admin_notices', [Admin::class, 'themeNotice']);
        add_action('add_meta_boxes', [Admin::class, 'metaBox']);
        add_action('save_post_' . self::POST_TYPE, [Admin::class, 'saveMetaBox']);
        add_filter('body_class', [Frontend::class, 'bodyClass']);
        add_filter('pre_set_site_transient_update_plugins', [Updater::class, 'checkForUpdates']);
        add_filter('plugins_api', [Updater::class, 'pluginApi'], 10, 3);
        add_filter('plugin_action_links_' . plugin_basename(PKMT_FILE), [Admin::class, 'actionLinks']);
    }

    public static function loadTextDomain(): void
    {
        load_plugin_textdomain(
            'padangkita-microsite-tags',
            false,
            dirname(plugin_basename(PKMT_FILE)) . '/languages'
        );
    }

    public static function registerPostType(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Microsite Templates', 'padangkita-microsite-tags'),
                'singular_name' => __('Microsite Template', 'padangkita-microsite-tags'),
                'add_new_item' => __('Add Microsite Template', 'padangkita-microsite-tags'),
                'edit_item' => __('Edit Microsite Template', 'padangkita-microsite-tags'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => false,
            'show_in_rest' => true,
            'supports' => ['title', 'editor', 'revisions'],
            'capability_type' => 'post',
            'map_meta_cap' => true,
            'template_lock' => false,
        ]);
        register_post_meta(self::POST_TYPE, self::TAG_META, [
            'type' => 'integer',
            'single' => true,
            'show_in_rest' => true,
            'sanitize_callback' => 'absint',
            'auth_callback' => static fn (): bool => current_user_can('edit_posts'),
        ]);
        register_term_meta('post_tag', self::TERM_META, [
            'type' => 'integer',
            'single' => true,
            'show_in_rest' => true,
            'sanitize_callback' => 'absint',
            'auth_callback' => static fn (): bool => current_user_can('manage_options'),
        ]);
    }

    public static function isPadangkitaTheme(): bool
    {
        return get_template() === 'padangkita' || get_stylesheet() === 'padangkita';
    }

    public static function settings(): array
    {
        $defaults = [
            'ticker_symbols' => 'SP:SPX,NASDAQ:NDX,DJ:DJI,FTSE:UKX,XETR:DAX,TVC:GOLD,TVC:USOIL,FX:EURUSD,BITSTAMP:BTCUSD',
            'disclaimer' => 'Market coverage is general information only and is not investment advice. Prices shown by third-party widgets may be delayed.',
        ];
        $saved = get_option(self::OPTION, []);
        return array_merge($defaults, is_array($saved) ? $saved : []);
    }

    public static function sanitizeTemplateSettings(array $raw): array
    {
        $mode = static fn (mixed $value): string =>
            in_array($value, ['default', 'custom', 'disabled'], true) ? $value : 'default';
        $scheme = in_array($raw['color_scheme'] ?? '', ['default', 'light', 'dark', 'custom'], true)
            ? $raw['color_scheme'] : 'default';
        $color = static function (mixed $value): string {
            $value = sanitize_hex_color((string)$value);
            return $value ? $value : '';
        };
        return [
            'header_mode' => $mode($raw['header_mode'] ?? 'default'),
            'footer_mode' => $mode($raw['footer_mode'] ?? 'default'),
            'drawer_mode' => $mode($raw['drawer_mode'] ?? 'default'),
            'color_scheme' => $scheme,
            'background' => $color($raw['background'] ?? ''),
            'accent' => $color($raw['accent'] ?? ''),
            'logo_url' => esc_url_raw((string)($raw['logo_url'] ?? '')),
            'menu_id' => absint($raw['menu_id'] ?? 0),
            'footer_tagline' => sanitize_text_field((string)($raw['footer_tagline'] ?? '')),
        ];
    }

    public static function templateSettings(int $postId): array
    {
        $saved = get_post_meta($postId, '_pkmt_settings', true);
        return self::sanitizeTemplateSettings(is_array($saved) ? $saved : []);
    }

    public static function allowedBlocks(mixed $allowed, mixed $context): mixed
    {
        $post = is_object($context) ? ($context->post ?? null) : null;
        if (!is_object($post) || ($post->post_type ?? '') !== self::POST_TYPE) {
            return $allowed;
        }
        return [
            'padangkita/microsite-hero',
            'padangkita/microsite-article-list',
            'padangkita/microsite-ticker',
            'padangkita/microsite-disclaimer',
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
