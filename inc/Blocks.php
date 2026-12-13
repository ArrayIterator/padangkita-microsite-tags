<?php
declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use Throwable;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;

final class Blocks
{
    private static array $seen = [];

    public static function resetSeen(): void
    {
        self::$seen = [];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }

    private static function guard(string $name, callable $render): string
    {
        try {
            return (string)$render();
        } catch (Throwable $error) {
            Frontend::logError('block ' . $name, $error);
            $editor = (function_exists('wp_doing_rest') && wp_doing_rest())
                || (function_exists('is_admin') && is_admin());
            if (!$editor) {
                throw $error;
            }
            return '<div class="pkmt-preview-error" role="alert"><p>'
                . esc_html__('This block could not be rendered. Check its settings.', 'padangkita-microsite-tags')
                . '</p></div>';
        }
    }

    public static function register(): void
    {
        try {
            self::registerBlocks();
        } catch (Throwable $error) {
            Frontend::logError('block registration', $error);
        }
    }

    private static function registerBlocks(): void
    {
        wp_register_script(
            'pkmt-blocks',
            PKMT_URL . 'assets/js/blocks.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n'],
            PKMT_VERSION,
            true
        );
        register_block_type('padangkita/microsite-hero', [
            'editor_script' => 'pkmt-blocks',
            'render_callback' => [self::class, 'renderHero'],
            'attributes' => [
                'eyebrow' => ['type' => 'string', 'default' => ''],
                'title' => ['type' => 'string', 'default' => ''],
                'description' => ['type' => 'string', 'default' => ''],
                'accent' => ['type' => 'string', 'default' => 'primary'],
                'backgroundImage' => ['type' => 'string', 'default' => ''],
                'logoUrl' => ['type' => 'string', 'default' => ''],
            ],
            'supports' => ['align' => ['wide', 'full']],
        ]);
        register_block_type('padangkita/microsite-article-list', [
            'editor_script' => 'pkmt-blocks',
            'render_callback' => [self::class, 'renderArticleList'],
            'attributes' => [
                'uid' => ['type' => 'string', 'default' => 'list'],
                'heading' => ['type' => 'string', 'default' => ''],
                'tagSlug' => ['type' => 'string', 'default' => ''],
                'subtagSlug' => ['type' => 'string', 'default' => ''],
                'layout' => ['type' => 'string', 'default' => 'grid'],
                'count' => ['type' => 'number', 'default' => 6],
                'order' => ['type' => 'string', 'default' => 'latest'],
                'showImage' => ['type' => 'boolean', 'default' => true],
                'showExcerpt' => ['type' => 'boolean', 'default' => true],
                'showDate' => ['type' => 'boolean', 'default' => true],
                'showAuthor' => ['type' => 'boolean', 'default' => false],
                'pagination' => ['type' => 'string', 'default' => 'none'],
                'manualIds' => ['type' => 'string', 'default' => ''],
            ],
            'supports' => ['align' => ['wide', 'full']],
        ]);
        register_block_type('padangkita/microsite-ticker', [
            'editor_script' => 'pkmt-blocks',
            'render_callback' => [self::class, 'renderTicker'],
            'attributes' => [
                'symbols' => ['type' => 'string', 'default' => ''],
            ],
            'supports' => ['align' => ['wide', 'full']],
        ]);
        register_block_type('padangkita/microsite-disclaimer', [
            'editor_script' => 'pkmt-blocks',
            'render_callback' => [self::class, 'renderDisclaimer'],
            'attributes' => [
                'text' => ['type' => 'string', 'default' => ''],
            ],
        ]);
    }

    public static function renderHero(array $attrs): string
    {
        return self::guard('hero', static fn (): string => self::renderHeroInner($attrs));
    }

    private static function renderHeroInner(array $attrs): string
    {
        $accent = in_array($attrs['accent'] ?? '', ['primary', 'secondary', 'accent'], true)
            ? $attrs['accent'] : 'primary';
        $title = trim(self::text($attrs['title'] ?? ''));
        if ($title === '' && function_exists('single_tag_title')) {
            $title = (string)single_tag_title('', false);
        }
        $background = esc_url_raw(self::text($attrs['backgroundImage'] ?? ''));
        $logo = esc_url_raw(self::text($attrs['logoUrl'] ?? ''));
        ob_start();
        ?>
        <header class="pkmt-hero pkmt-hero--<?php echo esc_attr($accent); ?><?php echo $background ? ' pkmt-hero--media' : ''; ?>"
            <?php if ($background) : ?>style="background-image:url('<?php echo esc_url($background); ?>')"<?php endif; ?>>
            <div class="pkmt-hero__inner">
                <?php if ($logo) : ?>
                    <img class="pkmt-hero__logo" src="<?php echo esc_url($logo); ?>" alt="">
                <?php endif; ?>
                <?php if (!empty($attrs['eyebrow'])) : ?>
                    <p class="pkmt-hero__eyebrow"><?php echo esc_html(self::text($attrs['eyebrow'])); ?></p>
                <?php endif; ?>
                <h1 class="pkmt-hero__title"><?php echo esc_html($title); ?></h1>
                <?php if (!empty($attrs['description'])) : ?>
                    <p class="pkmt-hero__description"><?php echo esc_html(self::text($attrs['description'])); ?></p>
                <?php endif; ?>
            </div>
        </header>
        <?php
        return (string)ob_get_clean();
    }

    public static function renderArticleList(array $attrs): string
    {
        return self::guard('article list', static fn (): string => self::renderArticleListInner($attrs));
    }

    private static function renderArticleListInner(array $attrs): string
    {
        $attrs = self::sanitizeListAttrs($attrs);
        $page = 1;
        if ($attrs['pagination'] === 'pagination') {
            $key = 'pkmt_paged_' . $attrs['uid'];
            $page = isset($_GET[$key]) ? max(1, absint($_GET[$key])) : 1;
        }
        $result = self::queryArticles($attrs, $page, 0, self::$seen);
        foreach ($result['posts'] as $post) {
            self::$seen[] = (int)$post->ID;
        }
        return self::renderList($attrs, $result['posts'], $result['max_pages'], $page);
    }

    public static function sanitizeListAttrs(array $attrs): array
    {
        $layouts = ['lead-grid', 'grid', 'list-thumb', 'list-text', 'sidebar'];
        $orders = ['latest', 'hot', 'manual'];
        $pagination = ['none', 'pagination', 'load-more'];
        return [
            'uid' => sanitize_key((string)($attrs['uid'] ?? 'list')) ?: 'list',
            'heading' => sanitize_text_field(self::text($attrs['heading'] ?? '')),
            'tagSlug' => sanitize_title(self::text($attrs['tagSlug'] ?? '')),
            'subtagSlug' => sanitize_title(self::text($attrs['subtagSlug'] ?? '')),
            'layout' => in_array($attrs['layout'] ?? '', $layouts, true) ? $attrs['layout'] : 'grid',
            'count' => min(24, max(1, is_scalar($attrs['count'] ?? null) ? (int)$attrs['count'] : 6)),
            'order' => in_array($attrs['order'] ?? '', $orders, true) ? $attrs['order'] : 'latest',
            'showImage' => !empty($attrs['showImage']),
            'showExcerpt' => !empty($attrs['showExcerpt']),
            'showDate' => !empty($attrs['showDate']),
            'showAuthor' => !empty($attrs['showAuthor']),
            'pagination' => in_array($attrs['pagination'] ?? '', $pagination, true) ? $attrs['pagination'] : 'none',
            'manualIds' => sanitize_text_field(self::text($attrs['manualIds'] ?? '')),
        ];
    }

    public static function queryArticles(array $attrs, int $page, int $offset, array $exclude): array
    {
        if ($attrs['order'] === 'manual') {
            $ids = array_values(array_filter(array_map('absint', explode(',', $attrs['manualIds']))));
            $ids = array_values(array_diff($ids, $exclude));
            $query = new WP_Query([
                'post_type' => 'post',
                'post_status' => 'publish',
                'post__in' => $ids ?: [0],
                'orderby' => 'post__in',
                'posts_per_page' => $attrs['count'],
                'ignore_sticky_posts' => true,
            ]);
            return ['posts' => $query->posts, 'max_pages' => 1];
        }
        $tax = [];
        if ($attrs['tagSlug'] !== '') {
            $tax[] = ['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => [$attrs['tagSlug']]];
        }
        if ($attrs['subtagSlug'] !== '') {
            $tax[] = ['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => [$attrs['subtagSlug']]];
        }
        $base = [
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => $attrs['count'],
            'paged' => $page,
            'offset' => $offset,
            'post__not_in' => $exclude,
            'ignore_sticky_posts' => true,
            'no_found_rows' => $attrs['pagination'] !== 'pagination',
        ];
        if ($tax) {
            $base['tax_query'] = array_merge(['relation' => 'AND'], $tax);
        }
        if ($attrs['order'] !== 'hot' || $page > 1 || $offset > 0) {
            $query = new WP_Query($base);
            return ['posts' => $query->posts, 'max_pages' => (int)$query->max_num_pages];
        }
        $hotArgs = $base;
        $hotArgs['tax_query'] = array_merge(['relation' => 'AND'], $tax, [[
            'taxonomy' => 'post_tag',
            'field' => 'slug',
            'terms' => ['hot', 'featured'],
            'operator' => 'IN',
        ]]);
        $hot = new WP_Query($hotArgs);
        $posts = $hot->posts;
        if (count($posts) < $attrs['count']) {
            $restArgs = $base;
            $restArgs['posts_per_page'] = $attrs['count'] - count($posts);
            $restArgs['post__not_in'] = array_merge($exclude, wp_list_pluck($posts, 'ID'));
            $rest = new WP_Query($restArgs);
            $posts = array_merge($posts, $rest->posts);
        }
        return ['posts' => $posts, 'max_pages' => 1];
    }

    private static function renderList(array $attrs, array $posts, int $maxPages, int $page): string
    {
        ob_start();
        ?>
        <section class="pkmt-list pkmt-list--<?php echo esc_attr($attrs['layout']); ?>"
                 data-pkmt-list="<?php echo esc_attr($attrs['uid']); ?>">
            <?php if ($attrs['heading'] !== '') : ?>
                <div class="pkmt-list__head">
                    <h2 class="pkmt-list__heading"><?php echo esc_html($attrs['heading']); ?></h2>
                </div>
            <?php endif; ?>
            <?php if (!$posts) : ?>
                <p class="pkmt-list__empty"><?php esc_html_e('No stories here yet.', 'padangkita-microsite-tags'); ?></p>
            <?php else : ?>
                <div class="pkmt-list__items" data-pkmt-items>
                    <?php foreach ($posts as $index => $post) : ?>
                        <?php echo self::renderCard($attrs, $post, $index === 0 && $attrs['layout'] === 'lead-grid'); ?>
                    <?php endforeach; ?>
                </div>
                <?php if ($attrs['pagination'] === 'load-more') : ?>
                    <button type="button" class="pkmt-load-more" data-pkmt-load-more
                            data-attrs="<?php echo esc_attr(wp_json_encode($attrs)); ?>">
                        <?php esc_html_e('Load more', 'padangkita-microsite-tags'); ?>
                    </button>
                <?php elseif ($attrs['pagination'] === 'pagination' && $maxPages > 1) : ?>
                    <nav class="pkmt-pagination" aria-label="<?php esc_attr_e('Microsite pages', 'padangkita-microsite-tags'); ?>">
                        <?php for ($i = 1; $i <= $maxPages; $i++) : ?>
                            <a class="<?php echo $i === $page ? 'is-current' : ''; ?>"
                               href="<?php echo esc_url(add_query_arg('pkmt_paged_' . $attrs['uid'], $i)); ?>">
                                <?php echo esc_html((string)$i); ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    public static function renderCard(array $attrs, object $post, bool $lead): string
    {
        $permalink = get_permalink($post);
        ob_start();
        ?>
        <article class="pkmt-card<?php echo $lead ? ' pkmt-card--lead' : ''; ?>"
                 data-pkmt-post-id="<?php echo esc_attr((string)$post->ID); ?>">
            <?php if ($attrs['showImage'] && has_post_thumbnail($post)) : ?>
                <a class="pkmt-card__media" href="<?php echo esc_url($permalink); ?>" tabindex="-1" aria-hidden="true">
                    <?php echo get_the_post_thumbnail($post, $lead ? 'large' : 'medium_large', ['loading' => 'lazy']); ?>
                </a>
            <?php endif; ?>
            <div class="pkmt-card__body">
                <h3 class="pkmt-card__title">
                    <a href="<?php echo esc_url($permalink); ?>"><?php echo esc_html(get_the_title($post)); ?></a>
                </h3>
                <?php if ($attrs['showExcerpt']) : ?>
                    <p class="pkmt-card__excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt($post), $lead ? 28 : 18)); ?></p>
                <?php endif; ?>
                <?php if ($attrs['showDate'] || $attrs['showAuthor']) : ?>
                    <p class="pkmt-card__meta">
                        <?php if ($attrs['showAuthor']) : ?>
                            <span><?php echo esc_html(get_the_author_meta('display_name', (int)$post->post_author)); ?></span>
                        <?php endif; ?>
                        <?php if ($attrs['showDate']) : ?>
                            <time datetime="<?php echo esc_attr(get_the_date('c', $post)); ?>">
                                <?php echo esc_html(get_the_date('', $post)); ?>
                            </time>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        </article>
        <?php
        return (string)ob_get_clean();
    }

    public static function sanitizeSymbols(string $raw): array
    {
        $symbols = [];
        foreach (explode(',', $raw) as $symbol) {
            $symbol = strtoupper(trim($symbol));
            if (preg_match('/^[A-Z0-9:._-]{1,30}$/', $symbol) === 1) {
                $symbols[] = $symbol;
            }
        }
        return array_values(array_unique(array_slice($symbols, 0, 20)));
    }

    public static function renderTicker(array $attrs): string
    {
        return self::guard('ticker', static fn (): string => self::renderTickerInner($attrs));
    }

    private static function renderTickerInner(array $attrs): string
    {
        $raw = trim(self::text($attrs['symbols'] ?? ''));
        if ($raw === '') {
            $raw = self::text(Plugin::settings()['ticker_symbols'] ?? '');
        }
        $symbols = self::sanitizeSymbols($raw);
        if (!$symbols) {
            return '';
        }
        $config = [
            'symbols' => array_map(static fn (string $s): array => ['proName' => $s, 'title' => $s], $symbols),
            'showSymbolLogo' => false,
            'isTransparent' => true,
            'displayMode' => 'adaptive',
            'colorTheme' => 'light',
            'locale' => 'en',
        ];
        ob_start();
        ?>
        <div class="pkmt-ticker" data-pkmt-ticker data-config="<?php echo esc_attr(wp_json_encode($config)); ?>">
            <div class="pkmt-ticker__placeholder">
                <span><?php echo esc_html(implode('  |  ', $symbols)); ?></span>
                <button type="button" data-pkmt-ticker-load>
                    <?php esc_html_e('Load market ticker', 'padangkita-microsite-tags'); ?>
                </button>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    public static function renderDisclaimer(array $attrs): string
    {
        return self::guard('disclaimer', static fn (): string => self::renderDisclaimerInner($attrs));
    }

    private static function renderDisclaimerInner(array $attrs): string
    {
        $text = trim(self::text($attrs['text'] ?? ''));
        if ($text === '') {
            $text = self::text(Plugin::settings()['disclaimer'] ?? '');
        }
        if ($text === '') {
            return '';
        }
        return '<aside class="pkmt-disclaimer"><p>' . esc_html($text) . '</p></aside>';
    }

    public static function registerRoutes(): void
    {
        try {
            self::registerRoutesInner();
        } catch (Throwable $error) {
            Frontend::logError('route registration', $error);
        }
    }

    private static function registerRoutesInner(): void
    {
        register_rest_route('pkmt/v1', '/articles', [
            'methods' => 'GET',
            'callback' => [self::class, 'restArticles'],
            'permission_callback' => '__return_true',
            'args' => [
                'attrs' => ['type' => 'string', 'required' => true],
                'offset' => ['type' => 'integer', 'default' => 0],
                'exclude' => ['type' => 'string', 'default' => ''],
            ],
        ]);
    }

    public static function restArticles(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $decoded = json_decode((string)$request->get_param('attrs'), true);
            $attrs = self::sanitizeListAttrs(is_array($decoded) ? $decoded : []);
            $exclude = array_values(array_filter(array_map(
                'absint',
                explode(',', (string)$request->get_param('exclude'))
            )));
            $result = self::queryArticles($attrs, 1, max(0, (int)$request->get_param('offset')), $exclude);
            $html = '';
            foreach ($result['posts'] as $post) {
                $html .= self::renderCard($attrs, $post, false);
            }
            return new WP_REST_Response([
                'html' => $html,
                'ids' => array_map(static fn (object $p): int => (int)$p->ID, $result['posts']),
                'hasMore' => count($result['posts']) >= $attrs['count'],
            ]);
        } catch (Throwable $error) {
            Frontend::logError('article list load more', $error);
            return new WP_REST_Response(['html' => '', 'ids' => [], 'hasMore' => false]);
        }
    }
}
