<?php
declare(strict_types=1);

namespace Padangkita\MicrositeTags;

final class Frontend
{
    private static ?int $activeTemplateId = null;

    public static function shouldOverride(
        bool $isTag,
        bool $isPadangkita,
        ?string $templateStatus,
        bool $isPreview
    ): bool {
        if (!$isTag || !$isPadangkita || $templateStatus === null) {
            return false;
        }
        return $templateStatus === 'publish' || $isPreview;
    }

    public static function templateInclude(string $template): string
    {
        if (!is_tag()) {
            return $template;
        }
        $term = get_queried_object();
        if (!is_object($term) || empty($term->term_id)) {
            return $template;
        }
        $previewId = isset($_GET['pkmt_preview']) ? absint($_GET['pkmt_preview']) : 0;
        $isPreview = $previewId > 0
            && current_user_can('edit_posts')
            && isset($_GET['_wpnonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'pkmt_preview_' . $previewId);
        $templateId = $isPreview
            ? $previewId
            : (int)get_term_meta((int)$term->term_id, Plugin::TERM_META, true);
        if ($templateId <= 0) {
            return $template;
        }
        $post = get_post($templateId);
        $status = $post && $post->post_type === Plugin::POST_TYPE ? $post->post_status : null;
        if (!self::shouldOverride(true, Plugin::isPadangkitaTheme(), $status, (bool)$isPreview)) {
            return $template;
        }
        self::$activeTemplateId = $templateId;
        return PKMT_DIR . 'templates/tag-microsite.php';
    }

    public static function activeTemplate(): ?object
    {
        return self::$activeTemplateId ? get_post(self::$activeTemplateId) : null;
    }

    public static function bodyClass(array $classes): array
    {
        if (self::$activeTemplateId === null) {
            return $classes;
        }
        $settings = Plugin::templateSettings(self::$activeTemplateId);
        $classes[] = 'pkmt-header-' . $settings['header_mode'];
        $classes[] = 'pkmt-footer-' . $settings['footer_mode'];
        $classes[] = 'pkmt-drawer-' . $settings['drawer_mode'];
        $classes[] = 'pkmt-scheme-' . $settings['color_scheme'];
        return $classes;
    }

    public static function enqueue(): void
    {
        if (self::$activeTemplateId === null) {
            return;
        }
        wp_enqueue_style('pkmt-microsite', PKMT_URL . 'assets/css/microsite.css', [], PKMT_VERSION);
        wp_enqueue_script('pkmt-frontend', PKMT_URL . 'assets/js/frontend.js', [], PKMT_VERSION, true);
        wp_localize_script('pkmt-frontend', 'pkmtData', [
            'restUrl' => esc_url_raw(rest_url('pkmt/v1/articles')),
        ]);
    }

    public static function enqueueBlockAssets(): void
    {
        if (!is_admin()) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || ($screen->post_type ?? '') !== Plugin::POST_TYPE) {
            return;
        }
        wp_enqueue_style('pkmt-microsite', PKMT_URL . 'assets/css/microsite.css', [], PKMT_VERSION);
        wp_enqueue_style('pkmt-editor', PKMT_URL . 'assets/css/editor.css', ['pkmt-microsite'], PKMT_VERSION);
    }
}
