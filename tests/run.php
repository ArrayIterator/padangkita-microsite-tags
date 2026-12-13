<?php
declare(strict_types=1);

error_reporting(E_ALL);

$GLOBALS['pkmt_posts'] = [];
for ($i = 1; $i <= 12; $i++) {
    $post = new stdClass();
    $post->ID = $i;
    $post->post_title = 'Story ' . $i;
    $post->post_author = 2;
    $post->post_excerpt = 'Excerpt ' . $i;
    $post->tags = ['stock-market'];
    if ($i <= 3) {
        $post->tags[] = 'hot';
    }
    if ($i >= 10) {
        $post->tags[] = 'earnings';
    }
    $GLOBALS['pkmt_posts'][$i] = $post;
}

class WP_Query
{
    public array $posts = [];
    public int $max_num_pages = 1;

    public function __construct(array $args)
    {
        $posts = array_values($GLOBALS['pkmt_posts']);
        if (!empty($args['post__in'])) {
            $byId = $GLOBALS['pkmt_posts'];
            $posts = [];
            foreach ($args['post__in'] as $id) {
                if (isset($byId[$id])) {
                    $posts[] = $byId[$id];
                }
            }
        }
        foreach (($args['tax_query'] ?? []) as $clause) {
            if (!is_array($clause) || empty($clause['terms'])) {
                continue;
            }
            $terms = $clause['terms'];
            $posts = array_values(array_filter($posts, static function (object $post) use ($terms): bool {
                return array_intersect($terms, $post->tags) !== [];
            }));
        }
        if (!empty($args['post__not_in'])) {
            $exclude = array_map('intval', $args['post__not_in']);
            $posts = array_values(array_filter(
                $posts,
                static fn (object $post): bool => !in_array((int)$post->ID, $exclude, true)
            ));
        }
        $perPage = (int)($args['posts_per_page'] ?? 10);
        $this->max_num_pages = max(1, (int)ceil(count($posts) / max(1, $perPage)));
        $offset = (int)($args['offset'] ?? 0);
        if (($args['paged'] ?? 1) > 1) {
            $offset += ((int)$args['paged'] - 1) * $perPage;
        }
        $this->posts = array_slice($posts, $offset, $perPage);
    }
}

class WP_REST_Request
{
    public function __construct(private array $params)
    {
    }

    public function get_param(string $key): mixed
    {
        return $this->params[$key] ?? null;
    }
}

class WP_REST_Response
{
    public function __construct(public mixed $data)
    {
    }
}

function esc_html(mixed $text): string
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_attr(mixed $text): string
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_url(mixed $url): string
{
    return (string)$url;
}

function esc_html_e(string $text, string $domain = ''): void
{
    echo esc_html($text);
}

function esc_attr_e(string $text, string $domain = ''): void
{
    echo esc_attr($text);
}

function sanitize_key(string $key): string
{
    return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $key) ?? '');
}

function sanitize_title(string $title): string
{
    return trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $title) ?? ''), '-');
}

function sanitize_text_field(string $text): string
{
    return trim(strip_tags($text));
}

function absint(mixed $value): int
{
    return abs((int)$value);
}

function wp_json_encode(mixed $data): string
{
    return (string)json_encode($data);
}

function wp_list_pluck(array $list, string $field): array
{
    return array_map(static fn (object $item): mixed => $item->$field, $list);
}

function get_option(string $key, mixed $default = false): mixed
{
    return $default;
}

function get_permalink(object $post): string
{
    return 'https://example.test/story-' . $post->ID . '/';
}

function get_the_title(object $post): string
{
    return $post->post_title;
}

function get_the_excerpt(object $post): string
{
    return $post->post_excerpt;
}

function has_post_thumbnail(object $post): bool
{
    return false;
}

function get_the_post_thumbnail(object $post, string $size, array $attrs = []): string
{
    return '';
}

function wp_trim_words(string $text, int $words): string
{
    return implode(' ', array_slice(explode(' ', $text), 0, $words));
}

function get_the_author_meta(string $field, int $id): string
{
    return 'Insider';
}

function get_the_date(string $format, object $post): string
{
    return $format === 'c' ? '2026-12-14T00:00:00+00:00' : 'December 14, 2026';
}

function add_query_arg(string $key, mixed $value): string
{
    return '?' . $key . '=' . $value;
}

function sanitize_hex_color(string $color): ?string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : null;
}

function esc_url_raw(string $url): string
{
    return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

function get_post_meta(int $id, string $key, bool $single = false): mixed
{
    return '';
}

function single_tag_title(string $prefix = '', bool $display = true): string
{
    return 'Stock Market';
}

define('PKMT_VERSION', '0.1.0');
define('PKMT_FILE', __DIR__ . '/../padangkita-microsite-tags.php');
define('PKMT_DIR', __DIR__ . '/../');
define('PKMT_URL', 'https://example.test/wp-content/plugins/padangkita-microsite-tags/');
define('MINUTE_IN_SECONDS', 60);

require __DIR__ . '/../inc/Presets.php';
require __DIR__ . '/../inc/Blocks.php';
require __DIR__ . '/../inc/Frontend.php';
require __DIR__ . '/../inc/Updater.php';
require __DIR__ . '/../inc/Plugin.php';

use Padangkita\MicrositeTags\Blocks;
use Padangkita\MicrositeTags\Frontend;
use Padangkita\MicrositeTags\Presets;
use Padangkita\MicrositeTags\Updater;

$failures = 0;
function check(string $name, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}

check('draft template keeps theme archive', Frontend::shouldOverride(true, true, 'draft', false) === false);
check('published template overrides', Frontend::shouldOverride(true, true, 'publish', false) === true);
check('preview overrides draft', Frontend::shouldOverride(true, true, 'draft', true) === true);
check('other theme skips override', Frontend::shouldOverride(true, false, 'publish', false) === false);
check('non-tag skips override', Frontend::shouldOverride(false, true, 'publish', false) === false);

Blocks::resetSeen();
$first = Blocks::renderArticleList([
    'uid' => 'a', 'heading' => 'Latest', 'tagSlug' => 'stock-market', 'subtagSlug' => '',
    'layout' => 'lead-grid', 'count' => 4, 'order' => 'hot',
    'showImage' => false, 'showExcerpt' => true, 'showDate' => true, 'showAuthor' => false,
    'pagination' => 'none', 'manualIds' => '',
]);
$second = Blocks::renderArticleList([
    'uid' => 'b', 'heading' => 'Earnings', 'tagSlug' => 'stock-market', 'subtagSlug' => 'earnings',
    'layout' => 'grid', 'count' => 6, 'order' => 'latest',
    'showImage' => false, 'showExcerpt' => true, 'showDate' => true, 'showAuthor' => false,
    'pagination' => 'none', 'manualIds' => '',
]);
preg_match_all('/data-pkmt-post-id="(\d+)"/', $first . $second, $matches);
check('sections dedupe articles', count($matches[1]) === count(array_unique($matches[1])));
check('hot stories lead first section', str_contains($first, 'Story 1'));
check('subtag section filters', str_contains($second, 'Story 10') && !str_contains($second, 'Story 5<'));

$manual = Blocks::renderArticleList([
    'uid' => 'c', 'heading' => '', 'tagSlug' => '', 'subtagSlug' => '',
    'layout' => 'list-text', 'count' => 3, 'order' => 'manual',
    'showImage' => false, 'showExcerpt' => false, 'showDate' => false, 'showAuthor' => false,
    'pagination' => 'none', 'manualIds' => '9,7',
]);
check('manual order respected', strpos($manual, 'Story 9') < strpos($manual, 'Story 7'));

$symbols = Blocks::sanitizeSymbols('NASDAQ:NDX, bad symbol!, FTSE:UKX, x');
check('ticker symbols whitelist', $symbols === ['NASDAQ:NDX', 'FTSE:UKX', 'X']);

$preset = Presets::content('stock-market-analyst', 'stock-market', 'Stock Market Analyst');
check('preset builds block template', str_contains($preset, 'wp:padangkita/microsite-hero')
    && str_contains($preset, '"tagSlug":"stock-market"')
    && str_contains($preset, '"subtagSlug":"earnings"'));
check('preset creates no page markup', !str_contains($preset, 'wp:core/page'));

$release = Updater::parseRelease([
    'tag_name' => 'v0.2.0',
    'html_url' => 'https://github.com/ArrayIterator/padangkita-microsite-tags/releases/tag/v0.2.0',
    'body' => 'Changes',
    'assets' => [
        ['name' => 'other.zip', 'browser_download_url' => 'https://example.test/other.zip'],
        ['name' => 'padangkita-microsite-tags-0.2.0.zip', 'browser_download_url' => 'https://example.test/pkg.zip'],
    ],
]);
check('updater parses release package', ($release['version'] ?? '') === '0.2.0'
    && ($release['package'] ?? '') === 'https://example.test/pkg.zip');
check('updater version compare', Updater::isNewer('0.1.0', '0.2.0') && !Updater::isNewer('0.2.0', '0.2.0'));
check('updater rejects bad tag', Updater::parseRelease(['tag_name' => 'latest', 'assets' => []]) === null);

$hero = Blocks::renderHero(['eyebrow' => 'Markets', 'title' => 'Stock Market Analyst', 'description' => 'Desc', 'accent' => 'primary']);
check('hero renders title', str_contains($hero, 'Stock Market Analyst'));

$settings = Padangkita\MicrositeTags\Plugin::sanitizeTemplateSettings([
    'header_mode' => 'custom', 'footer_mode' => 'disabled', 'drawer_mode' => 'bogus',
    'color_scheme' => 'dark', 'background' => '#112233', 'accent' => 'red',
    'logo_url' => 'https://example.test/logo.png', 'menu_id' => '7', 'footer_tagline' => '#StockMarket',
]);
check('template display modes sanitize', $settings['header_mode'] === 'custom'
    && $settings['footer_mode'] === 'disabled' && $settings['drawer_mode'] === 'default'
    && $settings['color_scheme'] === 'dark' && $settings['accent'] === '' && $settings['menu_id'] === 7);

exit($failures > 0 ? 1 : 0);
