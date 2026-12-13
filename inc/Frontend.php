<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use Throwable;

final class Frontend
{
    private static ?int $activeTemplateId = null;
    private static bool $isPreview = false;
    private static ?array $activeSettings = null;
    private static string $renderedHeader = '';
    private static string $renderedContent = '';
    private static string $renderedFooter = '';

    public static function shouldOverride(
        bool $isTag,
        bool $isPadangkita,
        ?string $templateStatus,
        bool $isPreview
    ): bool {
        if (!$isTag || !$isPadangkita || $templateStatus === null) {
            return false;
        }
        return $templateStatus === 'published' || $isPreview;
    }

    public static function logError(string $context, Throwable $error): void
    {
        $message = $context . ': ' . $error->getMessage();
        error_log('[padangkita-microsite-tags] ' . $message);
        try {
            if (function_exists('set_transient')) {
                set_transient('pkmt_last_error', [
                    'message' => $message,
                    'time' => time(),
                ], DAY_IN_SECONDS);
            }
        } catch (Throwable) {
            // Logging must never break the page it is reporting on.
        }
    }

    public static function isPreviewRequest(
        int $previewId,
        int $termId,
        string $targetType = 'tag'
    ): bool {
        try {
            if ($previewId <= 0 || $termId <= 0 || !current_user_can('manage_options')) {
                return false;
            }
            if (
                !isset($_GET['_wpnonce'])
                || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'pkmt_preview_' . $previewId)
            ) {
                return false;
            }
            $template = Templates::get($previewId);
            return $template !== null && $template['target_type'] === $targetType
                && $template['target_id'] === $termId;
        } catch (Throwable $error) {
            self::logError('preview check', $error);
            return false;
        }
    }

    public static function virtualTemplateFile(int $templateId): string
    {
        return 'pkmt-microsite-' . $templateId . '.php';
    }

    public static function pageTemplates(array $templates): array
    {
        try {
            foreach (Templates::publishedPageTemplates() as $template) {
                $name = trim((string)$template['name']);
                $templates[self::virtualTemplateFile((int)$template['id'])] =
                    $name !== '' ? $name : __('Microsite template', 'padangkita-microsite-tags');
            }
        } catch (Throwable $error) {
            self::logError('page template list', $error);
        }
        return $templates;
    }

    private static function selectedPageTemplateId(int $pageId): int
    {
        try {
            $file = (string)get_post_meta($pageId, '_wp_page_template', true);
            if (preg_match('/^pkmt-microsite-(\d+)\.php$/', $file, $match) === 1) {
                return (int)$match[1];
            }
        } catch (Throwable $error) {
            self::logError('selected page template', $error);
        }
        return 0;
    }

    public static function templateInclude(string $template): string
    {
        $isPreview = false;
        try {
            $isTag = is_tag();
            $isPage = function_exists('is_page') && is_page();
            if ((!$isTag && !$isPage) || !Plugin::isPadangkitaTheme()) {
                return $template;
            }
            $targetType = $isPage ? 'page' : 'tag';
            $object = get_queried_object();
            $targetId = 0;
            if (is_object($object)) {
                $targetId = $isPage ? (int)($object->ID ?? 0) : (int)($object->term_id ?? 0);
            }
            if ($targetId <= 0 && $isPage && function_exists('get_the_ID')) {
                $targetId = (int)get_the_ID();
            }
            if ($targetId <= 0) {
                return $template;
            }
            $previewId = isset($_GET['pkmt_preview']) ? absint($_GET['pkmt_preview']) : 0;
            $isPreview = self::isPreviewRequest($previewId, $targetId, $targetType);
            if ($isPreview) {
                $row = Templates::get($previewId);
            } elseif ($isPage) {
                $selectedId = self::selectedPageTemplateId($targetId);
                if ($selectedId > 0) {
                    $selected = Templates::get($selectedId);
                    if (
                        $selected === null
                        || $selected['target_type'] !== 'page'
                        || $selected['status'] !== 'published'
                    ) {
                        return $template;
                    }
                    $row = $selected;
                } else {
                    $row = Templates::publishedForTarget($targetType, $targetId);
                }
            } else {
                $row = Templates::publishedForTarget($targetType, $targetId);
            }
            if ($row === null) {
                return $template;
            }
            if (!self::shouldOverride(true, true, $row['status'], $isPreview)) {
                return $template;
            }
            self::prepare($row, is_object($object) ? $object : new \stdClass(), $isPreview);
            return PKMT_DIR . 'templates/tag-microsite.php';
        } catch (Throwable $error) {
            self::logError('template loader', $error);
            if ($isPreview) {
                self::preparePreviewError();
                return PKMT_DIR . 'templates/tag-microsite.php';
            }
            self::reset();
            return $template;
        }
    }

    private static function prepare(array $row, object $term, bool $isPreview): void
    {
        $settings = $row['settings'];
        $title = trim((string)$row['name']);
        if ($title === '') {
            $title = ($row['target_type'] ?? 'tag') === 'page'
                ? (string)get_the_title((int)$row['target_id'])
                : (string)single_tag_title('', false);
        }
        $content = (string)$row['blocks'];
        if (trim($content) === '') {
            throw new \RuntimeException('Microsite template is empty.');
        }
        Blocks::resetSeen();
        Livescore::resetRendered();
        self::$activeTemplateId = (int)$row['id'];
        self::$isPreview = $isPreview;
        $rendered = do_blocks($content);
        if (!is_string($rendered) || trim($rendered) === '') {
            throw new \RuntimeException('Microsite template rendered no content.');
        }
        $header = '';
        if (
            $settings['header_mode'] === 'default'
            && class_exists('PadangKita\\Breadcrumb\\Breadcrumb')
        ) {
            ob_start();
            try {
                \PadangKita\Breadcrumb\Breadcrumb::render('breadcrumb');
                $header = (string)ob_get_clean();
            } catch (Throwable $error) {
                ob_end_clean();
                throw $error;
            }
        }
        if ($settings['header_mode'] === 'custom' || $settings['drawer_mode'] === 'custom') {
            $header .= self::renderCustomHeader($settings, $title, $term);
        }
        $footer = $settings['footer_mode'] === 'custom'
            ? self::renderCustomFooter($settings, $title)
            : '';

        self::$activeTemplateId = (int)$row['id'];
        self::$isPreview = $isPreview;
        self::$activeSettings = $settings;
        self::$renderedHeader = $header;
        self::$renderedContent = $rendered;
        self::$renderedFooter = $footer;
    }

    private static function preparePreviewError(): void
    {
        self::$activeTemplateId = null;
        self::$isPreview = true;
        self::$activeSettings = Plugin::sanitizeTemplateSettings([]);
        self::$renderedHeader = '';
        self::$renderedFooter = '';
        self::$renderedContent = '<div class="pkmt-preview-error" role="alert"><p>'
            . esc_html__(
                'This microsite template could not be rendered. The theme archive is still serving visitors. Check the template blocks and try the preview again.',
                'padangkita-microsite-tags'
            )
            . '</p></div>';
    }

    private static function reset(): void
    {
        self::$activeTemplateId = null;
        self::$isPreview = false;
        self::$activeSettings = null;
        self::$renderedHeader = '';
        self::$renderedContent = '';
        self::$renderedFooter = '';
    }

    private static function termUrl(object $term): string
    {
        if (!empty($term->ID) && empty($term->term_id)) {
            $url = get_permalink((int)$term->ID);
            return is_string($url) ? $url : home_url('/');
        }
        $url = get_term_link($term);
        return is_string($url) ? $url : home_url('/');
    }

    private static function menuHtml(int $menuId, string $class, int $depth): string
    {
        if ($menuId <= 0) {
            return '';
        }
        ob_start();
        try {
            wp_nav_menu([
                'menu' => $menuId,
                'container' => 'nav',
                'container_class' => $class,
                'depth' => $depth,
                'fallback_cb' => false,
            ]);
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    private static function renderCustomHeader(array $settings, string $title, object $term): string
    {
        ob_start();
        try {
            ?>
            <div class="pkmt-custom-header">
                <?php if ($settings['drawer_mode'] === 'custom') : ?>
                    <button type="button" class="pkmt-drawer-toggle" data-pkmt-drawer-open
                            aria-label="<?php esc_attr_e('Open menu', 'padangkita-microsite-tags'); ?>">&#9776;</button>
                <?php endif; ?>
                <a class="pkmt-custom-header__brand" href="<?php echo esc_url(self::termUrl($term)); ?>">
                    <?php if ($settings['logo_url'] !== '') : ?>
                        <img src="<?php echo esc_url($settings['logo_url']); ?>" alt="">
                    <?php endif; ?>
                    <span><?php echo esc_html($title); ?></span>
                </a>
                <?php if ($settings['header_mode'] === 'custom') : ?>
                    <?php echo self::menuHtml($settings['menu_id'], 'pkmt-custom-header__nav', 1); ?>
                    <form class="pkmt-custom-header__search" role="search" method="get"
                          action="<?php echo esc_url(home_url('/')); ?>">
                        <input type="search" name="s" placeholder="<?php esc_attr_e('Search', 'padangkita-microsite-tags'); ?>">
                        <button type="submit"><?php esc_html_e('Search', 'padangkita-microsite-tags'); ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($settings['drawer_mode'] === 'custom') : ?>
                <div class="pkmt-drawer-backdrop" data-pkmt-drawer-close hidden></div>
                <aside class="pkmt-drawer" data-pkmt-drawer hidden
                       aria-label="<?php esc_attr_e('Microsite menu', 'padangkita-microsite-tags'); ?>">
                    <div class="pkmt-drawer__head">
                        <strong><?php echo esc_html($title); ?></strong>
                        <button type="button" data-pkmt-drawer-close
                                aria-label="<?php esc_attr_e('Close menu', 'padangkita-microsite-tags'); ?>">&times;</button>
                    </div>
                    <?php $menu = self::menuHtml($settings['menu_id'], 'pkmt-drawer__nav', 2); ?>
                    <?php if ($menu !== '') : ?>
                        <?php echo $menu; ?>
                    <?php else : ?>
                        <nav class="pkmt-drawer__nav"><ul>
                            <li><a href="<?php echo esc_url(self::termUrl($term)); ?>"><?php echo esc_html($title); ?></a></li>
                            <li><a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Home', 'padangkita-microsite-tags'); ?></a></li>
                        </ul></nav>
                    <?php endif; ?>
                </aside>
            <?php endif; ?>
            <?php
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    private static function renderCustomFooter(array $settings, string $title): string
    {
        ob_start();
        try {
            ?>
            <footer class="pkmt-custom-footer">
                <?php if ($settings['logo_url'] !== '') : ?>
                    <img src="<?php echo esc_url($settings['logo_url']); ?>" alt="">
                <?php endif; ?>
                <strong><?php echo esc_html($title); ?></strong>
                <?php if ($settings['footer_tagline'] !== '') : ?>
                    <p><?php echo esc_html($settings['footer_tagline']); ?></p>
                <?php endif; ?>
                <?php echo self::menuHtml($settings['menu_id'], 'pkmt-custom-footer__nav', 1); ?>
            </footer>
            <?php
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    public static function activeTemplate(): ?array
    {
        try {
            return self::$activeTemplateId ? Templates::get(self::$activeTemplateId) : null;
        } catch (Throwable $error) {
            self::logError('active template', $error);
            return null;
        }
    }

    public static function isPreview(): bool
    {
        return self::$isPreview;
    }

    public static function activeSettings(): array
    {
        return self::$activeSettings ?? Plugin::sanitizeTemplateSettings([]);
    }

    public static function renderedHeader(): string
    {
        return self::$renderedHeader;
    }

    public static function renderedContent(): string
    {
        return self::$renderedContent;
    }

    public static function renderedFooter(): string
    {
        return self::$renderedFooter;
    }

    public static function bodyClass(array $classes): array
    {
        try {
            if (self::$activeSettings === null) {
                return $classes;
            }
            $settings = self::$activeSettings;
            $classes[] = 'pkmt-header-' . $settings['header_mode'];
            $classes[] = 'pkmt-footer-' . $settings['footer_mode'];
            $classes[] = 'pkmt-drawer-' . $settings['drawer_mode'];
            $classes[] = 'pkmt-scheme-' . $settings['color_scheme'];
            if (self::$isPreview) {
                $classes[] = 'pkmt-preview';
            }
            return $classes;
        } catch (Throwable $error) {
            self::logError('body class', $error);
            return $classes;
        }
    }

    public static function enqueue(): void
    {
        try {
            if (self::$activeSettings === null) {
                return;
            }
            wp_enqueue_style('pkmt-microsite', PKMT_URL . 'assets/css/microsite.css', [], PKMT_VERSION);
            wp_enqueue_script('pkmt-frontend', PKMT_URL . 'assets/js/frontend.js', [], PKMT_VERSION, true);
            wp_localize_script('pkmt-frontend', 'pkmtData', [
                'restUrl' => esc_url_raw(rest_url('pkmt/v1/articles')),
                'livescoreUrl' => esc_url_raw(rest_url('pkmt/v1/livescore')),
                /* translators: %s: update time in UTC */
                'updatedLabel' => __('Updated %s UTC', 'padangkita-microsite-tags'),
            ]);
        } catch (Throwable $error) {
            self::logError('enqueue', $error);
        }
    }

    public static function enqueueBlockAssets(): void
    {
        try {
            if (!is_admin()) {
                return;
            }
            if (($_GET['page'] ?? '') !== 'pkmt-builder') {
                return;
            }
            wp_enqueue_style('pkmt-microsite', PKMT_URL . 'assets/css/microsite.css', [], PKMT_VERSION);
            wp_enqueue_style('pkmt-editor', PKMT_URL . 'assets/css/editor.css', ['pkmt-microsite'], PKMT_VERSION);
        } catch (Throwable $error) {
            self::logError('editor assets', $error);
        }
    }
}
