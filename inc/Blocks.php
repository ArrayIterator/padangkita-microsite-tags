<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use Throwable;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;

final class Blocks
{
    public const MAX_COUNT = 24;
    public const MAX_EXCLUDE = 200;
    public const MAX_OFFSET = 480;
    public const SEARCH_LIMIT = 20;
    private const CACHE_TTL = 300;
    private const SEARCH_CACHE_TTL = 60;
    public const DEFAULT_SYMBOLS = 'SP:SPX,NASDAQ:NDX,DJ:DJI,FTSE:UKX,XETR:DAX,TVC:GOLD,TVC:USOIL,FX:EURUSD,BITSTAMP:BTCUSD';
    public const DEFAULT_DISCLAIMER = 'Market coverage is general information only and is not investment advice. Prices shown by third-party widgets may be delayed.';

    private static array $seen = [];
    private static array $primed = [];

    public static function resetSeen(): void
    {
        self::$seen = [];
        self::$primed = [];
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
        wp_register_style(
            'pkmt-select2',
            PKMT_URL . 'assets/vendor/select2/select2.min.css',
            [],
            '4.1.0-rc.0'
        );
        wp_register_script(
            'pkmt-select2',
            PKMT_URL . 'assets/vendor/select2/select2.min.js',
            ['jquery'],
            '4.1.0-rc.0',
            true
        );
        wp_register_script(
            'pkmt-blocks',
            PKMT_URL . 'assets/js/blocks.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'jquery', 'pkmt-select2'],
            PKMT_VERSION,
            true
        );
        wp_set_script_translations('pkmt-blocks', 'padangkita-microsite-tags', PKMT_DIR . 'languages');
        wp_localize_script('pkmt-blocks', 'pkmtSearch', [
            'restUrl' => esc_url_raw(rest_url('pkmt/v1/search')),
            'nonce' => wp_create_nonce('wp_rest'),
        ]);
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
        Livescore::registerBlock();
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
            <?php if ($background) :
                ?>style="background-image:url('<?php echo esc_url($background); ?>')"<?php
            endif; ?>>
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
        return self::renderList($attrs, $result['posts'], $result['max_pages'], $page, $result['has_more']);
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
            'count' => min(self::MAX_COUNT, max(1, is_scalar($attrs['count'] ?? null) ? (int)$attrs['count'] : 6)),
            'order' => in_array($attrs['order'] ?? '', $orders, true) ? $attrs['order'] : 'latest',
            'showImage' => !empty($attrs['showImage']),
            'showExcerpt' => !empty($attrs['showExcerpt']),
            'showDate' => !empty($attrs['showDate']),
            'showAuthor' => !empty($attrs['showAuthor']),
            'pagination' => in_array($attrs['pagination'] ?? '', $pagination, true) ? $attrs['pagination'] : 'none',
            'manualIds' => sanitize_text_field(self::text($attrs['manualIds'] ?? '')),
        ];
    }

    private static function bypassCache(): bool
    {
        try {
            if (function_exists('is_admin') && is_admin()) {
                return true;
            }
            return function_exists('current_user_can') && current_user_can('manage_options');
        } catch (Throwable) {
            return true;
        }
    }

    public static function invalidateCache(): void
    {
        try {
            $generation = (int)get_option('pkmt_article_cache_gen', 1);
            update_option('pkmt_article_cache_gen', $generation + 1, false);
        } catch (Throwable $error) {
            Frontend::logError('article cache invalidation', $error);
        }
    }

    private static function cacheKey(array $attrs, int $page, int $offset, array $exclude): string
    {
        $generation = 1;
        try {
            $generation = max(1, (int)get_option('pkmt_article_cache_gen', 1));
        } catch (Throwable) {
        }
        $parts = [
            $generation, $attrs['tagSlug'], $attrs['subtagSlug'], $attrs['count'],
            $attrs['order'], $attrs['manualIds'], $attrs['pagination'],
            $page, $offset, implode(',', $exclude),
        ];
        return 'pkmt_articles_' . hash('sha256', implode('|', array_map('strval', $parts)));
    }

    private static function termId(string $slug): int
    {
        if ($slug === '') {
            return 0;
        }
        $key = 'pkmt_term_' . hash('sha256', $slug);
        try {
            $cached = get_transient($key);
            if (is_numeric($cached)) {
                return (int)$cached;
            }
            $term = get_term_by('slug', $slug, 'post_tag');
            $id = is_object($term) ? (int)$term->term_id : 0;
            set_transient($key, $id, self::CACHE_TTL);
            return $id;
        } catch (Throwable $error) {
            Frontend::logError('tag lookup', $error);
            return 0;
        }
    }

    private static function primePosts(array $ids, array $attrs): array
    {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        $fresh = array_values(array_diff($ids, self::$primed));
        if ($fresh) {
            try {
                if (function_exists('_prime_post_caches')) {
                    _prime_post_caches($fresh, !empty($attrs['showImage']), false);
                }
                if (!empty($attrs['showAuthor']) && function_exists('update_post_author_caches')) {
                    update_post_author_caches($fresh);
                }
            } catch (Throwable $error) {
                Frontend::logError('post cache prime', $error);
            }
            self::$primed = array_merge(self::$primed, $fresh);
        }
        $posts = [];
        foreach ($ids as $id) {
            $post = get_post($id);
            if (is_object($post)) {
                $posts[] = $post;
            }
        }
        return $posts;
    }

    private static function queryIds(array $args): array
    {
        $query = new WP_Query($args);
        return array_values(array_filter(array_map('absint', is_array($query->posts) ? $query->posts : [])));
    }

    public static function queryArticles(array $attrs, int $page, int $offset, array $exclude): array
    {
        $attrs = self::sanitizeListAttrs($attrs);
        $page = min(50, max(1, $page));
        $offset = min(self::MAX_OFFSET, max(0, $offset));
        $exclude = array_slice(array_values(array_unique(array_filter(array_map('absint', $exclude)))), 0, self::MAX_EXCLUDE);
        $key = self::cacheKey($attrs, $page, $offset, $exclude);
        if (!self::bypassCache()) {
            try {
                $cached = get_transient($key);
                if (is_array($cached) && isset($cached['ids'], $cached['max_pages'], $cached['has_more'])) {
                    $ids = array_slice(array_map('absint', (array)$cached['ids']), 0, self::MAX_COUNT);
                    return [
                        'posts' => self::primePosts($ids, $attrs),
                        'ids' => $ids,
                        'max_pages' => (int)$cached['max_pages'],
                        'has_more' => (bool)$cached['has_more'],
                    ];
                }
            } catch (Throwable $error) {
                Frontend::logError('article cache read', $error);
            }
        }

        $ids = [];
        $maxPages = 1;
        $hasMore = false;
        if ($attrs['order'] === 'manual') {
            $manual = array_slice(
                array_values(array_unique(array_filter(array_map('absint', explode(',', $attrs['manualIds']))))),
                0,
                self::MAX_COUNT
            );
            $manual = array_values(array_diff($manual, $exclude));
            $found = $manual ? self::queryIds([
                'post_type' => 'post',
                'post_status' => 'publish',
                'post__in' => $manual,
                'orderby' => 'post__in',
                'posts_per_page' => self::MAX_COUNT,
                'ignore_sticky_posts' => true,
                'no_found_rows' => true,
                'fields' => 'ids',
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]) : [];
            $order = array_flip($manual);
            usort($found, static fn (int $a, int $b): int => ($order[$a] ?? 0) <=> ($order[$b] ?? 0));
            $ids = array_slice($found, 0, $attrs['count']);
        } else {
            $tax = [];
            $missing = false;
            foreach ([$attrs['tagSlug'], $attrs['subtagSlug']] as $slug) {
                if ($slug === '') {
                    continue;
                }
                $termId = self::termId($slug);
                if ($termId <= 0) {
                    $missing = true;
                    break;
                }
                $tax[] = ['taxonomy' => 'post_tag', 'field' => 'term_id', 'terms' => [$termId]];
            }
            if (!$missing) {
                $paginated = $attrs['pagination'] === 'pagination';
                $base = [
                    'post_type' => 'post',
                    'post_status' => 'publish',
                    'posts_per_page' => $paginated ? $attrs['count'] : $attrs['count'] + 1,
                    'paged' => $page,
                    'offset' => $offset,
                    'post__not_in' => $exclude,
                    'ignore_sticky_posts' => true,
                    'no_found_rows' => !$paginated,
                    'fields' => 'ids',
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                ];
                if ($tax) {
                    $base['tax_query'] = array_merge(['relation' => 'AND'], $tax);
                }
                if ($attrs['order'] !== 'hot' || $page > 1 || $offset > 0) {
                    $query = new WP_Query($base);
                    $found = array_values(array_filter(array_map('absint', is_array($query->posts) ? $query->posts : [])));
                    $maxPages = $paginated ? max(1, (int)$query->max_num_pages) : 1;
                    $hasMore = $paginated ? $page < $maxPages : count($found) > $attrs['count'];
                    $ids = array_slice($found, 0, $attrs['count']);
                } else {
                    $hotTax = $tax;
                    $hotIds = [];
                    foreach (['hot', 'featured'] as $slug) {
                        $termId = self::termId($slug);
                        if ($termId > 0) {
                            $hotIds[] = $termId;
                        }
                    }
                    if ($hotIds) {
                        $hotTax[] = [
                            'taxonomy' => 'post_tag', 'field' => 'term_id',
                            'terms' => $hotIds, 'operator' => 'IN',
                        ];
                        $hotArgs = $base;
                        $hotArgs['posts_per_page'] = $attrs['count'];
                        $hotArgs['tax_query'] = array_merge(['relation' => 'AND'], $hotTax);
                        $ids = self::queryIds($hotArgs);
                    }
                    if (count($ids) < $attrs['count']) {
                        $restArgs = $base;
                        $restArgs['posts_per_page'] = $attrs['count'] - count($ids) + 1;
                        $restArgs['post__not_in'] = array_slice(
                            array_values(array_unique(array_merge($exclude, $ids))),
                            0,
                            self::MAX_EXCLUDE
                        );
                        $rest = self::queryIds($restArgs);
                        $hasMore = count($rest) > $attrs['count'] - count($ids);
                        $ids = array_merge($ids, array_slice($rest, 0, $attrs['count'] - count($ids)));
                    } else {
                        $hasMore = true;
                    }
                }
            }
        }

        $ids = array_slice(array_values(array_unique($ids)), 0, $attrs['count']);
        if (!self::bypassCache()) {
            try {
                set_transient($key, [
                    'ids' => $ids, 'max_pages' => $maxPages, 'has_more' => $hasMore,
                ], self::CACHE_TTL);
            } catch (Throwable $error) {
                Frontend::logError('article cache write', $error);
            }
        }
        return [
            'posts' => self::primePosts($ids, $attrs),
            'ids' => $ids,
            'max_pages' => $maxPages,
            'has_more' => $hasMore,
        ];
    }

    private static function renderList(array $attrs, array $posts, int $maxPages, int $page, bool $hasMore = false): string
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
                <?php if ($attrs['pagination'] === 'load-more' && $hasMore) : ?>
                    <button type="button" class="pkmt-load-more" data-pkmt-load-more
                            data-token="<?php echo esc_attr(RestGuard::issueToken('articles', self::articlesBinding($attrs))); ?>"
                            data-attrs="<?php echo esc_attr(wp_json_encode($attrs)); ?>">
                        <?php esc_html_e('Load more', 'padangkita-microsite-tags'); ?>
                    </button>
                <?php elseif ($attrs['pagination'] === 'pagination' && $maxPages > 1) : ?>
                    <nav class="pkmt-pagination" aria-label="<?php esc_attr_e('Microsite pages', 'padangkita-microsite-tags'); ?>">
                        <?php
                        $pages = array_values(array_unique(array_filter(
                            [1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $maxPages],
                            static fn (int $i): bool => $i >= 1 && $i <= $maxPages
                        )));
                        sort($pages);
                        $previous = 0;
                        foreach ($pages as $i) :
                            if ($previous && $i > $previous + 1) {
                                echo '<span aria-hidden="true">&hellip;</span>';
                            }
                            $previous = $i;
                            ?>
                            <a class="<?php echo $i === $page ? 'is-current' : ''; ?>"
                               href="<?php echo esc_url(add_query_arg('pkmt_paged_' . $attrs['uid'], $i)); ?>">
                                <?php echo esc_html((string)$i); ?>
                            </a>
                        <?php endforeach; ?>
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
            $raw = self::DEFAULT_SYMBOLS;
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
            $text = self::DEFAULT_DISCLAIMER;
        }
        if ($text === '') {
            return '';
        }
        return '<aside class="pkmt-disclaimer"><p>' . esc_html($text) . '</p></aside>';
    }

    public static function articlesBinding(array $attrs): string
    {
        $attrs = self::sanitizeListAttrs($attrs);
        return $attrs['uid'] . '|' . $attrs['tagSlug'] . '|' . $attrs['subtagSlug'];
    }

    public static function blocksContainArticleList(string $blocks, array $attrs): bool
    {
        $attrs = self::sanitizeListAttrs($attrs);
        if (!preg_match_all('/wp:padangkita\/microsite-article-list\s+(\{.*?\})\s+\/-->/s', $blocks, $matches)) {
            return false;
        }
        foreach ($matches[1] as $json) {
            $found = json_decode($json, true);
            if (is_array($found) && self::articlesBinding($found) === self::articlesBinding($attrs)) {
                return true;
            }
        }
        return false;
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
        register_rest_route('pkmt/v1', '/search', [
            'methods' => 'GET',
            'callback' => [self::class, 'restSearch'],
            'permission_callback' => [self::class, 'searchPermission'],
            'args' => [
                'type' => ['type' => 'string', 'default' => 'tag'],
                'q' => ['type' => 'string', 'default' => ''],
                'value' => ['type' => 'string', 'default' => 'id'],
                'ids' => ['type' => 'string', 'default' => ''],
            ],
        ]);
    }

    public static function searchPermission(WP_REST_Request $request): bool
    {
        return RestGuard::adminAllowed($request);
    }

    public static function restSearch(WP_REST_Request $request): WP_REST_Response
    {
        if (!RestGuard::adminAllowed($request)) {
            return RestGuard::forbiddenResponse(['results' => []]);
        }
        try {
            $rawType = (string)$request->get_param('type');
            $type = in_array($rawType, ['post', 'league', 'page'], true) ? $rawType : 'tag';
            if ($type === 'league') {
                return new WP_REST_Response([
                    'results' => Livescore::searchLeagues((string)$request->get_param('q')),
                ]);
            }
            $taxonomy = sanitize_key((string)($request->get_param('taxonomy') ?: 'post_tag'));
            if ($type === 'tag' && ($taxonomy !== 'post_tag' || !taxonomy_exists($taxonomy))) {
                return new WP_REST_Response(['results' => []], 400);
            }
            $query = substr(sanitize_text_field((string)$request->get_param('q')), 0, 80);
            $value = (string)$request->get_param('value') === 'slug' ? 'slug' : 'id';
            $ids = array_slice(array_values(array_unique(array_filter(array_map(
                'absint',
                explode(',', (string)$request->get_param('ids'))
            )))), 0, self::MAX_COUNT);
            $key = 'pkmt_search_' . hash('sha256', implode('|', [
                $type, strtolower($query), $value, implode(',', $ids),
                (int)get_option('pkmt_article_cache_gen', 1),
            ]));
            $cached = get_transient($key);
            if (is_array($cached)) {
                return new WP_REST_Response(['results' => array_slice($cached, 0, self::SEARCH_LIMIT)]);
            }
            $results = [];
            if ($type === 'tag') {
                $args = [
                    'taxonomy' => $taxonomy,
                    'hide_empty' => false,
                    'number' => self::SEARCH_LIMIT,
                    'orderby' => 'name',
                    'order' => 'ASC',
                ];
                if ($ids) {
                    $args['include'] = $ids;
                    $args['number'] = count($ids);
                } elseif ($query !== '') {
                    $args['search'] = $query;
                }
                $terms = get_terms($args);
                if (is_wp_error($terms)) {
                    throw new \RuntimeException('Could not load the terms.');
                }
                foreach (is_array($terms) ? array_slice($terms, 0, self::SEARCH_LIMIT) : [] as $term) {
                    if (!is_object($term)) {
                        continue;
                    }
                    $results[] = [
                        'id' => $value === 'slug' ? (string)$term->slug : (int)$term->term_id,
                        'text' => $term->name . ' (' . (int)$term->count . ')',
                    ];
                }
            } else {
                $args = [
                    'post_type' => $type === 'page' ? 'page' : 'post',
                    'post_status' => 'publish',
                    'posts_per_page' => self::SEARCH_LIMIT,
                    'ignore_sticky_posts' => true,
                    'no_found_rows' => true,
                    'fields' => 'ids',
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                ];
                if ($ids) {
                    $args['post__in'] = $ids;
                    $args['orderby'] = 'post__in';
                    $args['posts_per_page'] = count($ids);
                } elseif ($query !== '') {
                    $args['s'] = $query;
                }
                foreach (self::queryIds($args) as $id) {
                    $results[] = ['id' => $id, 'text' => get_the_title($id)];
                }
                $results = array_slice($results, 0, self::SEARCH_LIMIT);
            }
            set_transient($key, $results, self::SEARCH_CACHE_TTL);
            return new WP_REST_Response(['results' => $results]);
        } catch (Throwable $error) {
            Frontend::logError('microsite search', $error);
            return new WP_REST_Response(['results' => []]);
        }
    }

    public static function restArticles(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $decoded = json_decode((string)$request->get_param('attrs'), true);
            $attrs = self::sanitizeListAttrs(is_array($decoded) ? $decoded : []);
            $allowed = RestGuard::publicAllowed(
                $request,
                'articles',
                self::articlesBinding($attrs),
                static fn (string $blocks): bool => self::blocksContainArticleList($blocks, $attrs),
                90
            );
            if (!$allowed) {
                return RestGuard::forbiddenResponse(['html' => '', 'ids' => [], 'hasMore' => false]);
            }
            $exclude = array_slice(array_values(array_unique(array_filter(array_map(
                'absint',
                explode(',', (string)$request->get_param('exclude'))
            )))), 0, self::MAX_EXCLUDE);
            $offset = min(self::MAX_OFFSET, max(0, (int)$request->get_param('offset')));
            $result = self::queryArticles($attrs, 1, $offset, $exclude);
            $html = '';
            foreach ($result['posts'] as $post) {
                $html .= self::renderCard($attrs, $post, false);
            }
            return new WP_REST_Response([
                'html' => $html,
                'ids' => array_slice($result['ids'], 0, self::MAX_COUNT),
                'hasMore' => $result['has_more'] && $offset < self::MAX_OFFSET,
            ]);
        } catch (Throwable $error) {
            Frontend::logError('article list load more', $error);
            return new WP_REST_Response(['html' => '', 'ids' => [], 'hasMore' => false]);
        }
    }
}
