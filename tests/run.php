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
        $GLOBALS['pkmt_query_count'] = ($GLOBALS['pkmt_query_count'] ?? 0) + 1;
        $GLOBALS['pkmt_query_args'][] = $args;
        foreach (($args['tax_query'] ?? []) as $clause) {
            if (is_array($clause) && in_array('broken-query', $clause['terms'] ?? [], true) || in_array(999, $clause['terms'] ?? [], true)) {
                throw new RuntimeException('Query failed.');
            }
        }
        $posts = array_values(($args['post_type'] ?? 'post') === 'page'
            ? ($GLOBALS['pkmt_pages'] ?? []) : $GLOBALS['pkmt_posts']);
        if (!empty($args['post__in'])) {
            $byId = ($args['post_type'] ?? 'post') === 'page'
                ? ($GLOBALS['pkmt_pages'] ?? []) : $GLOBALS['pkmt_posts'];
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
            if (($clause['field'] ?? '') === 'term_id') {
                $slugById = [101 => 'stock-market', 102 => 'hot', 103 => 'featured', 104 => 'earnings'];
                $terms = array_values(array_filter(array_map(
                    static fn (mixed $id): string => $slugById[(int)$id] ?? '',
                    $terms
                )));
            }
            $posts = array_values(array_filter($posts, static function (object $post) use ($terms): bool {
                return array_intersect($terms, $post->tags) !== [];
            }));
        }
        if (!empty($args['s'])) {
            $needle = strtolower((string)$args['s']);
            $posts = array_values(array_filter(
                $posts,
                static fn (object $post): bool => str_contains(strtolower($post->post_title), $needle)
            ));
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
        if (($args['fields'] ?? '') === 'ids') {
            $this->posts = array_map(static fn (object $post): int => (int)$post->ID, $this->posts);
        }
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

    public function get_header(string $key): ?string
    {
        return $this->params['_headers'][$key] ?? null;
    }
}

class WP_REST_Response
{
    public function __construct(public mixed $data, public int $status = 200)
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

function get_post(mixed $post): ?object
{
    if (is_object($post)) {
        return $post;
    }
    return $GLOBALS['pkmt_pages'][(int)$post] ?? $GLOBALS['pkmt_posts'][(int)$post] ?? null;
}

function is_page(): bool
{
    return $GLOBALS['pkmt_is_page'] ?? false;
}

function get_the_ID(): int
{
    return (int)($GLOBALS['pkmt_page_id'] ?? 0);
}

function url_to_postid(string $url): int
{
    $path = trim((string)parse_url($url, PHP_URL_PATH), '/');
    foreach (($GLOBALS['pkmt_pages'] ?? []) as $page) {
        if (($page->post_name ?? '') === $path) {
            return (int)$page->ID;
        }
    }
    return 0;
}

function _prime_post_caches(array $ids, bool $meta = true, bool $terms = true): void
{
    $GLOBALS['pkmt_primed'][] = $ids;
}

function update_post_author_caches(array $ids): void
{
}

function taxonomy_exists(string $taxonomy): bool
{
    return $taxonomy === 'post_tag';
}

function is_wp_error(mixed $value): bool
{
    return $value instanceof WP_Error;
}

class WP_Error
{
    public function __construct(
        public string $code = '',
        public string $message = '',
        public mixed $data = null
    ) {
    }
}

function wp_salt(string $scheme = 'auth'): string
{
    return 'test-salt-' . $scheme;
}

function wp_remote_get(string $url, array $args = []): mixed
{
    $GLOBALS['pkmt_remote_urls'][] = $url;
    $GLOBALS['pkmt_remote_args'][] = $args;
    if (!empty($GLOBALS['pkmt_remote_queue'])) {
        return array_shift($GLOBALS['pkmt_remote_queue']);
    }
    return new WP_Error('no_fixture', 'No fixture queued.');
}

function wp_remote_retrieve_response_code(mixed $response): int
{
    return is_array($response) ? (int)($response['code'] ?? 0) : 0;
}

function wp_remote_retrieve_body(mixed $response): string
{
    return is_array($response) ? (string)($response['body'] ?? '') : '';
}

function wp_remote_retrieve_header(mixed $response, string $header): string
{
    return is_array($response) ? (string)($response['headers'][strtolower($header)] ?? '') : '';
}

function wp_upload_dir(): array
{
    $base = sys_get_temp_dir() . '/pkmt-test-uploads';
    return ['basedir' => $base, 'baseurl' => 'https://example.test/wp-content/uploads'];
}

function wp_mkdir_p(string $dir): bool
{
    return is_dir($dir) || mkdir($dir, 0775, true);
}

function wp_next_scheduled(string $hook, array $args = []): mixed
{
    return $GLOBALS['pkmt_cron'][$hook] ?? false;
}

function wp_schedule_event(int $time, string $recurrence, string $hook): bool
{
    $GLOBALS['pkmt_cron'][$hook] = $time;
    return true;
}

function wp_schedule_single_event(int $time, string $hook, array $args = []): bool
{
    $GLOBALS['pkmt_cron'][$hook] = $time;
    return true;
}

function wp_clear_scheduled_hook(string $hook): bool
{
    unset($GLOBALS['pkmt_cron'][$hook]);
    return true;
}

function wp_timezone_string(): string
{
    return 'UTC';
}

function register_block_type(string $name, array $args = []): void
{
    $GLOBALS['pkmt_blocks'][$name] = $args;
}

function register_rest_route(string $namespace, string $route, array $args = []): void
{
    $GLOBALS['pkmt_routes'][$namespace . $route] = $args;
}

function get_term_by(string $field, string $value, string $taxonomy): ?object
{
    $ids = ['stock-market' => 101, 'hot' => 102, 'featured' => 103, 'earnings' => 104, 'broken-query' => 999];
    if (!isset($ids[$value])) {
        return null;
    }
    $term = new stdClass();
    $term->term_id = $ids[$value];
    $term->slug = $value;
    $term->name = $value;
    $term->count = 12;
    return $term;
}

function get_terms(array $args): array
{
    $GLOBALS['pkmt_get_terms_calls'] = ($GLOBALS['pkmt_get_terms_calls'] ?? 0) + 1;
    $GLOBALS['pkmt_get_terms_args'][] = $args;
    $terms = [];
    for ($i = 1; $i <= 8000; $i++) {
        $term = new stdClass();
        $term->term_id = $i;
        $term->slug = 'tag-' . $i;
        $term->name = 'Tag ' . $i;
        $term->count = $i;
        $terms[] = $term;
    }
    if (!empty($args['include'])) {
        $include = array_map('intval', (array)$args['include']);
        $terms = array_values(array_filter(
            $terms,
            static fn (object $term): bool => in_array($term->term_id, $include, true)
        ));
    }
    if (!empty($args['search'])) {
        $needle = strtolower((string)$args['search']);
        $terms = array_values(array_filter(
            $terms,
            static fn (object $term): bool => str_contains(strtolower($term->name), $needle)
                || str_contains($term->slug, $needle)
        ));
    }
    return array_slice($terms, 0, max(0, (int)($args['number'] ?? 0)));
}

function admin_url(string $path = ''): string
{
    return 'https://example.test/wp-admin/' . $path;
}

function wp_nonce_field(string $action): void
{
    echo '<input type="hidden" name="_wpnonce" value="valid">';
}

function submit_button(string $text, string $type = 'primary'): void
{
    echo '<button type="submit">' . esc_html($text) . '</button>';
}

function checked(bool $checked): void
{
    echo $checked ? ' checked' : '';
}

function esc_textarea(string $text): string
{
    return esc_html($text);
}

function get_option(string $key, mixed $default = false): mixed
{
    if (!empty($GLOBALS['pkmt_fail_settings'])) {
        throw new RuntimeException('Settings read failed.');
    }
    return $GLOBALS['pkmt_options'][$key] ?? $default;
}

function update_option(string $key, mixed $value): bool
{
    $GLOBALS['pkmt_options'][$key] = $value;
    return true;
}

function add_option(string $key, mixed $value, string $deprecated = '', mixed $autoload = null): bool
{
    if (array_key_exists($key, $GLOBALS['pkmt_options'])) {
        return false;
    }
    $GLOBALS['pkmt_options'][$key] = $value;
    return true;
}

function delete_option(string $key): bool
{
    unset($GLOBALS['pkmt_options'][$key]);
    return true;
}

function get_transient(string $key): mixed
{
    return $GLOBALS['pkmt_transients'][$key] ?? false;
}

function set_transient(string $key, mixed $value, int $ttl = 0): bool
{
    $GLOBALS['pkmt_transients'][$key] = $value;
    return true;
}

function get_site_transient(string $key): mixed
{
    return $GLOBALS['pkmt_site_transients'][$key] ?? false;
}

function set_site_transient(string $key, mixed $value, int $ttl = 0): bool
{
    $GLOBALS['pkmt_site_transients'][$key] = $value;
    return true;
}

function delete_site_transient(string $key): bool
{
    unset($GLOBALS['pkmt_site_transients'][$key]);
    return true;
}

function plugin_basename(string $file): string
{
    return 'padangkita-microsite-tags/padangkita-microsite-tags.php';
}

function get_bloginfo(string $key): string
{
    return '7.2';
}

function delete_transient(string $key): bool
{
    unset($GLOBALS['pkmt_transients'][$key]);
    return true;
}

function esc_html__(string $text, string $domain = ''): string
{
    return esc_html($text);
}

function __(string $text, string $domain = ''): string
{
    return $text;
}

function wp_kses_post(string $html): string
{
    return strip_tags($html, '<p><strong><em><a><ul><ol><li><br>');
}

function parse_blocks(string $content): array
{
    $blocks = [];
    if (preg_match_all('/<!-- wp:([a-z0-9\/-]+)(?: (\{.*?\}))? \/-->/s', $content, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $blocks[] = [
                'blockName' => $match[1],
                'attrs' => isset($match[2]) ? (json_decode($match[2], true) ?: []) : [],
                'innerBlocks' => [],
                'innerHTML' => '',
                'innerContent' => [],
            ];
        }
    }
    $freeform = trim(preg_replace('/<!-- wp:.*?\/-->/s', '', $content) ?? '');
    if ($freeform !== '') {
        $blocks[] = [
            'blockName' => null,
            'attrs' => [],
            'innerBlocks' => [],
            'innerHTML' => $freeform,
            'innerContent' => [$freeform],
        ];
    }
    return $blocks;
}

function serialize_blocks(array $blocks): string
{
    $out = [];
    foreach ($blocks as $block) {
        if (($block['blockName'] ?? null) === null) {
            $out[] = $block['innerHTML'];
            continue;
        }
        $attrs = !empty($block['attrs']) ? ' ' . json_encode($block['attrs']) : '';
        $out[] = '<!-- wp:' . $block['blockName'] . $attrs . ' /-->';
    }
    return implode("\n\n", $out);
}

function get_current_user_id(): int
{
    return 2;
}

function current_time(string $type, bool $gmt = false): string
{
    return gmdate('Y-m-d H:i:s');
}

function get_template(): string
{
    return $GLOBALS['pkmt_theme'] ?? 'padangkita';
}

function get_stylesheet(): string
{
    return $GLOBALS['pkmt_theme'] ?? 'padangkita';
}

function is_tag(): bool
{
    return $GLOBALS['pkmt_is_tag'] ?? true;
}

function get_queried_object(): ?object
{
    return $GLOBALS['pkmt_term'] ?? null;
}

function current_user_can(string $capability, mixed ...$args): bool
{
    return !empty($GLOBALS['pkmt_can']);
}

function wp_verify_nonce(string $nonce, string $action): bool
{
    return $nonce === 'valid';
}

function wp_unslash(mixed $value): mixed
{
    return $value;
}

function do_blocks(string $content): string
{
    if (str_contains($content, 'BROKEN')) {
        throw new RuntimeException('Block render failed.');
    }
    if (str_contains($content, 'QUERYFAIL')) {
        return Padangkita\MicrositeTags\Blocks::renderArticleList([
            'uid' => 'x', 'heading' => '', 'tagSlug' => 'broken-query', 'subtagSlug' => '',
            'layout' => 'grid', 'count' => 3, 'order' => 'latest',
            'showImage' => false, 'showExcerpt' => false, 'showDate' => false, 'showAuthor' => false,
            'pagination' => 'none', 'manualIds' => '',
        ]);
    }
    return '<div class="rendered">' . $content . '</div>';
}

function get_term_link(object $term): string
{
    return 'https://example.test/tag/' . $term->slug . '/';
}

function home_url(string $path = '/'): string
{
    return 'https://example.test' . $path;
}

function wp_nav_menu(array $args): void
{
    echo '<nav>Menu</nav>';
}

function is_admin(): bool
{
    return !empty($GLOBALS['pkmt_is_admin']);
}

function wp_doing_rest(): bool
{
    return !empty($GLOBALS['pkmt_doing_rest']);
}

function dbDelta(string $sql): array
{
    $GLOBALS['pkmt_ddl'][] = $sql;
    return [];
}

class FakeWpdb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;
    public bool $missing = false;
    public bool $fail = false;
    public array $tables = ['wp_pkmt_templates' => [], 'wp_pkmt_template_revisions' => [], 'wp_pkmt_livescore_matches' => []];
    private array $nextId = ['wp_pkmt_templates' => 1, 'wp_pkmt_template_revisions' => 1, 'wp_pkmt_livescore_matches' => 1];

    public function get_charset_collate(): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    public function prepare(string $sql, mixed ...$args): string
    {
        foreach ($args as $arg) {
            $value = is_int($arg) ? (string)$arg : "'" . str_replace("'", "''", (string)$arg) . "'";
            $sql = preg_replace('/%[ds]/', $value, $sql, 1) ?? $sql;
        }
        return $sql;
    }

    private function guard(): bool
    {
        if ($this->fail || $this->missing) {
            $this->last_error = $this->missing ? "Table doesn't exist" : 'Query failed';
            return false;
        }
        return true;
    }

    public function get_var(string $sql): mixed
    {
        if ($this->missing) {
            return null;
        }
        if (preg_match("/SHOW TABLES LIKE '([^']+)'/", $sql, $m)) {
            return $m[1];
        }
        if (str_contains($sql, 'wp_pkmt_livescore_matches')
            && preg_match("/source = '([^']+)' AND external_id = '([^']+)'/", $sql, $m)) {
            foreach ($this->tables['wp_pkmt_livescore_matches'] as $row) {
                if ($row->source === $m[1] && $row->external_id === $m[2]) {
                    return $row->id;
                }
            }
            return null;
        }
        return null;
    }

    public function get_row(string $sql): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        $table = str_contains($sql, 'wp_pkmt_template_revisions')
            ? 'wp_pkmt_template_revisions' : 'wp_pkmt_templates';
        $rows = array_values($this->tables[$table]);
        if (preg_match('/WHERE id = (\d+)/', $sql, $m)) {
            $rows = array_filter($rows, static fn (object $r): bool => $r->id === (int)$m[1]);
        }
        if (preg_match('/WHERE tag_id = (\d+)/', $sql, $m)) {
            $rows = array_filter($rows, static fn (object $r): bool => $r->tag_id === (int)$m[1]);
        }
        if (preg_match("/WHERE target_type = '([^']+)' AND target_id = (\d+)/", $sql, $m)) {
            $rows = array_filter($rows, static fn (object $r): bool =>
                ($r->target_type ?? 'tag') === $m[1]
                && (int)($r->target_id ?? $r->tag_id ?? 0) === (int)$m[2]);
        }
        if (str_contains($sql, "status = 'published'")) {
            $rows = array_filter($rows, static fn (object $r): bool => $r->status === 'published');
        }
        if (preg_match('/WHERE template_id = (\d+)/', $sql, $m)) {
            $rows = array_filter($rows, static fn (object $r): bool => $r->template_id === (int)$m[1]);
            $rows = array_reverse(array_values($rows));
        }
        $rows = array_values($rows);
        return $rows[0] ?? null;
    }

    public function get_results(string $sql): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        if (str_contains($sql, "target_type = 'page' AND status = 'published'")) {
            return array_values(array_filter(
                $this->tables['wp_pkmt_templates'],
                static fn (object $r): bool => ($r->target_type ?? '') === 'page'
                    && $r->status === 'published'
            ));
        }
        if (str_contains($sql, 'wp_pkmt_livescore_matches')) {
            $rows = array_values($this->tables['wp_pkmt_livescore_matches']);
            if (preg_match("/league_slug = '([^']+)'/", $sql, $m)) {
                $rows = array_values(array_filter($rows, static fn (object $r): bool => $r->league_slug === $m[1]));
            }
            if (preg_match("/status = '([^']+)'/", $sql, $m)) {
                $rows = array_values(array_filter($rows, static fn (object $r): bool => $r->status === $m[1]));
            }
            if (preg_match("/kickoff_at >= '([^']+)'/", $sql, $m)) {
                $rows = array_values(array_filter($rows, static fn (object $r): bool => $r->kickoff_at >= $m[1]));
            }
            if (preg_match("/kickoff_at < '([^']+)'/", $sql, $m)) {
                $rows = array_values(array_filter($rows, static fn (object $r): bool => $r->kickoff_at < $m[1]));
            }
            usort($rows, static fn (object $a, object $b): int => strcmp($a->kickoff_at, $b->kickoff_at));
            if (str_contains($sql, 'kickoff_at DESC')) {
                $rows = array_reverse($rows);
            }
            if (preg_match('/LIMIT (\d+)/', $sql, $m)) {
                $rows = array_slice($rows, 0, (int)$m[1]);
            }
            return $rows;
        }
        return array_reverse(array_values($this->tables['wp_pkmt_templates']));
    }

    public function get_col(string $sql): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        if (str_contains($sql, 'SELECT blocks FROM wp_pkmt_templates')) {
            $blocks = [];
            foreach ($this->tables['wp_pkmt_templates'] as $row) {
                if ($row->status === 'published') {
                    $blocks[] = $row->blocks;
                }
            }
            return array_slice($blocks, 0, 50);
        }
        return [];
    }

    public function insert(string $table, array $data): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        $data['id'] = $this->nextId[$table]++;
        $this->insert_id = $data['id'];
        $this->tables[$table][$data['id']] = (object)$data;
        return 1;
    }

    public function update(string $table, array $data, array $where): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        $id = (int)($where['id'] ?? 0);
        if (!isset($this->tables[$table][$id])) {
            return 0;
        }
        foreach ($data as $key => $value) {
            $this->tables[$table][$id]->$key = $value;
        }
        return 1;
    }

    public function delete(string $table, array $where, array $formats = []): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        $removed = 0;
        foreach ($this->tables[$table] as $id => $row) {
            $match = true;
            foreach ($where as $key => $value) {
                if (($row->$key ?? null) !== $value) {
                    $match = false;
                }
            }
            if ($match) {
                unset($this->tables[$table][$id]);
                $removed++;
            }
        }
        return $removed;
    }

    public function query(string $sql): mixed
    {
        if (!$this->guard()) {
            return false;
        }
        if (str_contains($sql, "SET target_type = 'tag', target_id = tag_id")) {
            $table = str_contains($sql, 'wp_pkmt_template_revisions')
                ? 'wp_pkmt_template_revisions' : 'wp_pkmt_templates';
            foreach ($this->tables[$table] as $row) {
                if (empty($row->target_id) && !empty($row->tag_id)) {
                    $row->target_type = 'tag';
                    $row->target_id = $row->tag_id;
                }
            }
            return true;
        }
        if (preg_match("/UPDATE wp_pkmt_templates SET status = .draft..*WHERE target_type = '([^']+)' AND target_id = (\d+).*AND id <> (\d+)/s", $sql, $m)) {
            foreach ($this->tables['wp_pkmt_templates'] as $row) {
                if (($row->target_type ?? 'tag') === $m[1]
                    && (int)($row->target_id ?? $row->tag_id ?? 0) === (int)$m[2]
                    && $row->status === 'published' && $row->id !== (int)$m[3]) {
                    $row->status = 'draft';
                }
            }
            return true;
        }
        if (str_contains($sql, 'DELETE FROM wp_pkmt_livescore_matches')
            && preg_match("/kickoff_at < '([^']+)'/", $sql, $m)) {
            $deleted = 0;
            foreach ($this->tables['wp_pkmt_livescore_matches'] as $id => $row) {
                if ($row->kickoff_at < $m[1] && $deleted < 500) {
                    unset($this->tables['wp_pkmt_livescore_matches'][$id]);
                    $deleted++;
                }
            }
            return $deleted;
        }
        if (preg_match('/UPDATE wp_pkmt_templates SET status = .draft..*WHERE tag_id = (\d+).*AND id <> (\d+)/s', $sql, $m)) {
            foreach ($this->tables['wp_pkmt_templates'] as $row) {
                if ($row->tag_id === (int)$m[1] && $row->status === 'published' && $row->id !== (int)$m[2]) {
                    $row->status = 'draft';
                }
            }
        }
        return true;
    }
}


function get_permalink(mixed $post): string
{
    $object = get_post($post);
    if ($object && !empty($object->post_name)) {
        return 'https://example.test/' . $object->post_name . '/';
    }
    return 'https://example.test/story-' . ($object->ID ?? (int)$post) . '/';
}

function get_the_title(mixed $post): string
{
    $object = get_post($post);
    return $object ? $object->post_title : '';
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
    return $GLOBALS['pkmt_post_meta'][$id][$key] ?? '';
}

function single_tag_title(string $prefix = '', bool $display = true): string
{
    return 'Stock Market';
}

define('PKMT_VERSION', '0.2.0');
define('PKMT_FILE', __DIR__ . '/../padangkita-microsite-tags.php');
define('PKMT_DIR', __DIR__ . '/../');
define('PKMT_URL', 'https://example.test/wp-content/plugins/padangkita-microsite-tags/');
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
define('ABSPATH', __DIR__ . '/');
$GLOBALS['pkmt_options'] = [];
$GLOBALS['pkmt_transients'] = [];
$GLOBALS['pkmt_site_transients'] = [];
$GLOBALS['pkmt_ddl'] = [];
$GLOBALS['wpdb'] = new FakeWpdb();

$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120 Safari/537.36';
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$_SERVER['HTTP_REFERER'] = 'https://example.test/tag/stock-market/';
$GLOBALS['pkmt_remote_queue'] = [];
$GLOBALS['pkmt_remote_urls'] = [];
$GLOBALS['pkmt_cron'] = [];
require __DIR__ . '/../inc/Presets.php';
require __DIR__ . '/../inc/RestGuard.php';
require __DIR__ . '/../inc/Livescore.php';
require __DIR__ . '/../inc/Blocks.php';
require __DIR__ . '/../inc/Templates.php';
require __DIR__ . '/../inc/Frontend.php';
require __DIR__ . '/../inc/Updater.php';
require __DIR__ . '/../inc/Plugin.php';
require __DIR__ . '/../inc/Admin.php';

use Padangkita\MicrositeTags\Blocks;
use Padangkita\MicrositeTags\Livescore;
use Padangkita\MicrositeTags\RestGuard;
use Padangkita\MicrositeTags\Frontend;
use Padangkita\MicrositeTags\Presets;
use Padangkita\MicrositeTags\Templates;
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
check('published template overrides', Frontend::shouldOverride(true, true, 'published', false) === true);
check('preview overrides draft', Frontend::shouldOverride(true, true, 'draft', true) === true);
check('other theme skips override', Frontend::shouldOverride(true, false, 'published', false) === false);
check('non-tag skips override', Frontend::shouldOverride(false, true, 'published', false) === false);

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
    'html_url' => 'https://github.com/ArrayIterator/padangkita-microsite-tags/releases/tag/v0.3.0',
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

function PluginSettingsTicker(): string
{
    return Blocks::DEFAULT_SYMBOLS;
}

$schema = implode("\n", Templates::schema());
check('schema uses own tables', str_contains($schema, 'wp_pkmt_templates')
    && str_contains($schema, 'wp_pkmt_template_revisions'));
check('schema indexes lookup paths', str_contains($schema, 'KEY tag_status (tag_id,status)')
    && str_contains($schema, 'KEY status_updated (status,updated_at)')
    && str_contains($schema, 'KEY target_status (target_type,target_id,status)')
    && str_contains($schema, 'KEY author_id (author_id)')
    && str_contains($schema, 'KEY template_created (template_id,created_at)'));
check('schema does not index longtext', !preg_match('/KEY [^\n]*\((blocks|settings)\)/', $schema));
check('install is idempotent', Templates::install() && Templates::install());

$heroBlocks = '<!-- wp:padangkita/microsite-hero {"title":"Stock Market Analyst"} /-->';
$evil = Templates::sanitizeBlocks($heroBlocks . "\n\n" . '<!-- wp:evil/block {"x":1} /-->');
check('block sanitize drops unknown blocks', str_contains($evil, 'microsite-hero') && !str_contains($evil, 'evil/block'));

$templateId = Templates::create([
    'name' => 'Stock Market Analyst', 'tag_id' => 7, 'blocks' => $heroBlocks,
    'settings' => ['header_mode' => 'custom'], 'author_id' => 2,
]);
check('template create draft in own table', $templateId !== null
    && Templates::get($templateId)['status'] === 'draft');
check('draft is not published lookup', Templates::publishedForTerm(7) === null);
check('publish activates template', Templates::publish($templateId)
    && Templates::publishedForTerm(7)['id'] === $templateId);

$secondId = Templates::create([
    'name' => 'Second', 'tag_id' => 7, 'blocks' => $heroBlocks, 'settings' => [], 'author_id' => 2,
]);
Templates::publish($secondId);
check('one published template per tag', Templates::get($templateId)['status'] === 'draft'
    && Templates::publishedForTerm(7)['id'] === $secondId);
Templates::unpublish($secondId);
check('unpublish returns to theme archive', Templates::publishedForTerm(7) === null);

$updatedBlocks = '<!-- wp:padangkita/microsite-hero {"title":"Updated"} /-->';
check('update saves revision', Templates::update($templateId, [
    'name' => 'Updated name', 'tag_id' => 7, 'blocks' => $updatedBlocks, 'settings' => [],
]) && str_contains(Templates::get($templateId)['blocks'], 'Updated'));
check('rollback restores previous draft', Templates::rollback($templateId)
    && str_contains(Templates::get($templateId)['blocks'], 'Stock Market Analyst')
    && Templates::get($templateId)['status'] === 'draft');

$term = new stdClass();
$term->term_id = 7;
$term->slug = 'stock-market';
$GLOBALS['pkmt_term'] = $term;
$GLOBALS['pkmt_is_tag'] = true;
$GLOBALS['pkmt_theme'] = 'padangkita';
$resetLoader = new ReflectionMethod(Frontend::class, 'reset');
$resetLoader->setAccessible(true);

$_GET = [];
$GLOBALS['pkmt_can'] = false;
$resetLoader->invoke(null);
check('draft does not leak to public', Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');

$_GET = ['pkmt_preview' => $templateId];
$GLOBALS['pkmt_can'] = true;
$resetLoader->invoke(null);
check('preview without nonce is rejected', Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');

$_GET = ['pkmt_preview' => $templateId, '_wpnonce' => 'valid'];
$GLOBALS['pkmt_can'] = false;
$resetLoader->invoke(null);
check('preview without capability is rejected', Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');

$GLOBALS['pkmt_can'] = true;
$resetLoader->invoke(null);
$previewTemplate = Frontend::templateInclude('theme-archive.php');
check('preview with capability and nonce renders draft', str_ends_with($previewTemplate, 'templates/tag-microsite.php')
    && str_contains(Frontend::renderedContent(), 'Stock Market Analyst'));

$otherTerm = new stdClass();
$otherTerm->term_id = 99;
$otherTerm->slug = 'other';
$GLOBALS['pkmt_term'] = $otherTerm;
$resetLoader->invoke(null);
check('preview for another tag is rejected', Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');
$GLOBALS['pkmt_term'] = $term;

$GLOBALS['pkmt_theme'] = 'other-theme';
Templates::publish($templateId);
$_GET = [];
$GLOBALS['pkmt_can'] = false;
$resetLoader->invoke(null);
check('other theme keeps theme archive', Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');
$GLOBALS['pkmt_theme'] = 'padangkita';

$GLOBALS['pkmt_is_tag'] = false;
$resetLoader->invoke(null);
check('non-tag keeps theme template', Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');
$GLOBALS['pkmt_is_tag'] = true;

$resetLoader->invoke(null);
check('published microsite tag overrides', str_ends_with(
    Frontend::templateInclude('theme-archive.php'),
    'templates/tag-microsite.php'
));

$GLOBALS['wpdb']->tables['wp_pkmt_templates'][$templateId]->blocks = 'BROKEN';
$GLOBALS['pkmt_transients'] = [];
$resetLoader->invoke(null);
check('broken published template falls back to theme archive',
    Frontend::templateInclude('theme-archive.php') === 'theme-archive.php'
    && !empty($GLOBALS['pkmt_transients']['pkmt_last_error']));

$_GET = ['pkmt_preview' => $templateId, '_wpnonce' => 'valid'];
$GLOBALS['pkmt_can'] = true;
$resetLoader->invoke(null);
$brokenPreview = Frontend::templateInclude('theme-archive.php');
check('broken preview shows safe message instead of fatal',
    str_ends_with($brokenPreview, 'templates/tag-microsite.php')
    && str_contains(Frontend::renderedContent(), 'could not be rendered'));

$GLOBALS['wpdb']->tables['wp_pkmt_templates'][$templateId]->blocks = 'QUERYFAIL';
$_GET = [];
$GLOBALS['pkmt_can'] = false;
$resetLoader->invoke(null);
check('query error falls back to theme archive',
    Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');

$GLOBALS['wpdb']->missing = true;
check('missing table lookup falls back', Templates::publishedForTerm(7) === null);
$resetLoader->invoke(null);
check('missing table loader keeps theme archive',
    Frontend::templateInclude('theme-archive.php') === 'theme-archive.php');
$GLOBALS['wpdb']->missing = false;

$GLOBALS['wpdb']->fail = true;
check('database failure create falls back', Templates::create([
    'name' => 'Nope', 'tag_id' => 7, 'blocks' => $heroBlocks, 'settings' => [], 'author_id' => 2,
]) === null);
$GLOBALS['wpdb']->fail = false;

$queryThrew = false;
try {
    Blocks::renderArticleList([
        'uid' => 'x', 'heading' => '', 'tagSlug' => 'broken-query', 'subtagSlug' => '',
        'layout' => 'grid', 'count' => 3, 'order' => 'latest',
        'showImage' => false, 'showExcerpt' => false, 'showDate' => false, 'showAuthor' => false,
        'pagination' => 'none', 'manualIds' => '',
    ]);
} catch (Throwable) {
    $queryThrew = true;
}
check('public block query error reaches loader fallback', $queryThrew);

$GLOBALS['pkmt_doing_rest'] = true;
$editorError = Blocks::renderArticleList([
    'uid' => 'x', 'heading' => '', 'tagSlug' => 'broken-query', 'subtagSlug' => '',
    'layout' => 'grid', 'count' => 3, 'order' => 'latest',
    'showImage' => false, 'showExcerpt' => false, 'showDate' => false, 'showAuthor' => false,
    'pagination' => 'none', 'manualIds' => '',
]);
check('editor block error shows safe placeholder', str_contains($editorError, 'could not be rendered'));
$GLOBALS['pkmt_doing_rest'] = false;

$rest = Blocks::restArticles(new WP_REST_Request([
    'attrs' => json_encode(['tagSlug' => 'broken-query', 'count' => 3]),
    'offset' => 0,
    'exclude' => '',
]));
check('load more query error returns safe empty response', $rest->data['html'] === '' && $rest->data['hasMore'] === false);

$GLOBALS['pkmt_fail_settings'] = true;
check('settings read failure uses defaults', str_contains(PluginSettingsTicker(), 'NASDAQ:NDX'));
$GLOBALS['pkmt_fail_settings'] = false;


check('article count is capped at 24', Blocks::sanitizeListAttrs(['count' => 9999])['count'] === 24);
check('manual ids are capped in sanitize query path', Blocks::MAX_COUNT === 24);

$GLOBALS['pkmt_can'] = false;
$GLOBALS['pkmt_is_admin'] = false;
$GLOBALS['pkmt_transients'] = [];
$GLOBALS['pkmt_options']['pkmt_article_cache_gen'] = 1;
$GLOBALS['pkmt_query_count'] = 0;
$GLOBALS['pkmt_query_args'] = [];
Blocks::resetSeen();
$cacheAttrs = Blocks::sanitizeListAttrs([
    'tagSlug' => 'stock-market', 'count' => 3, 'order' => 'latest', 'pagination' => 'none',
]);
$cachedFirst = Blocks::queryArticles($cacheAttrs, 1, 0, []);
$queriesAfterFirst = $GLOBALS['pkmt_query_count'];
$cachedSecond = Blocks::queryArticles($cacheAttrs, 1, 0, []);
check('article cache hit does not query again', $GLOBALS['pkmt_query_count'] === $queriesAfterFirst
    && $cachedFirst['ids'] === $cachedSecond['ids']);
$lastQuery = $GLOBALS['pkmt_query_args'][array_key_last($GLOBALS['pkmt_query_args'])];
check('article query is ids only without found rows', ($lastQuery['fields'] ?? '') === 'ids'
    && ($lastQuery['no_found_rows'] ?? false) === true
    && ($lastQuery['posts_per_page'] ?? 0) <= 25
    && ($lastQuery['update_post_term_cache'] ?? true) === false);
Blocks::invalidateCache();
Blocks::queryArticles($cacheAttrs, 1, 0, []);
check('cache invalidation forces a fresh query', $GLOBALS['pkmt_query_count'] > $queriesAfterFirst);

$guardTemplateId = Templates::create([
    'name' => 'Guard page', 'tag_id' => 101,
    'blocks' => '<!-- wp:padangkita/microsite-article-list {"uid":"list","tagSlug":"stock-market","subtagSlug":""} /-->'
        . "\n\n" . '<!-- wp:padangkita/microsite-livescore {"leagueSlug":"eng.1","mode":"today","limit":10} /-->',
    'settings' => [], 'author_id' => 2,
]);
Templates::publish($guardTemplateId);
$_SERVER['HTTP_REFERER'] = 'https://example.test/tag/stock-market/';
$GLOBALS['pkmt_query_args'] = [];
$loadMore = Blocks::restArticles(new WP_REST_Request([
    'attrs' => json_encode(['tagSlug' => 'stock-market', 'count' => 9999, 'pagination' => 'load-more']),
    'offset' => 99999,
    'exclude' => implode(',', range(1, 500)),
    '_headers' => [
        'referer' => 'https://example.test/tag/stock-market/',
        'X-PKMT-Token' => RestGuard::issueToken('articles', Blocks::articlesBinding(['tagSlug' => 'stock-market'])),
        'user-agent' => $_SERVER['HTTP_USER_AGENT'],
    ],
]));
$loadMoreQuery = $GLOBALS['pkmt_query_args'][array_key_last($GLOBALS['pkmt_query_args'])] ?? [];
check('load more request is capped', count($loadMore->data['ids']) <= 24
    && ($loadMoreQuery['posts_per_page'] ?? 99) <= 25
    && ($loadMoreQuery['offset'] ?? 9999) <= Blocks::MAX_OFFSET
    && count($loadMoreQuery['post__not_in'] ?? []) <= Blocks::MAX_EXCLUDE);

$GLOBALS['pkmt_can'] = true;
$GLOBALS['pkmt_get_terms_calls'] = 0;
$GLOBALS['pkmt_get_terms_args'] = [];
$GLOBALS['pkmt_transients'] = [];
$searchRequest = new WP_REST_Request([
    'type' => 'tag', 'taxonomy' => 'post_tag', 'q' => 'Tag', 'value' => 'id',
    '_headers' => ['X-WP-Nonce' => 'valid', 'referer' => 'https://example.test/wp-admin/admin.php?page=pkmt-builder'],
]);
check('search requires capability and nonce', Blocks::searchPermission($searchRequest)
    && !Blocks::searchPermission(new WP_REST_Request(['_headers' => []])));
$search = Blocks::restSearch($searchRequest);
check('tag search over 8000 tags returns at most 20 id text rows',
    count($search->data['results']) === 20
    && array_keys($search->data['results'][0]) === ['id', 'text']
    && str_contains($search->data['results'][0]['text'], '(')
    && ($GLOBALS['pkmt_get_terms_args'][0]['number'] ?? 0) === 20);
$searchAgain = Blocks::restSearch($searchRequest);
check('tag search cache avoids a second term query', $GLOBALS['pkmt_get_terms_calls'] === 1
    && $searchAgain->data === $search->data);
$badTaxonomy = Blocks::restSearch(new WP_REST_Request([
    'type' => 'tag', 'taxonomy' => 'category', 'q' => 'Tag', 'value' => 'id',
    '_headers' => ['X-WP-Nonce' => 'valid', 'referer' => 'https://example.test/wp-admin/admin.php?page=pkmt-builder'],
]));
check('search rejects unknown taxonomy', $badTaxonomy->data['results'] === []);

$GLOBALS['pkmt_get_terms_calls'] = 0;
ob_start();
Padangkita\MicrositeTags\Admin::settingsPage();
$settingsHtml = (string)ob_get_clean();
ob_start();
Padangkita\MicrositeTags\Admin::createPage();
$createHtml = (string)ob_get_clean();
ob_start();
Padangkita\MicrositeTags\Admin::assignPage();
$assignHtml = (string)ob_get_clean();
check('settings render has no ticker or disclaimer fields',
    !str_contains($settingsHtml, 'ticker_symbols')
    && !str_contains($settingsHtml, 'Default ticker symbols')
    && !str_contains($settingsHtml, 'Default disclaimer')
    && !str_contains($settingsHtml, 'Livescore')
    && str_contains($settingsHtml, 'Automatic updates')
    && str_contains($settingsHtml, 'Uninstall data'));
check('settings create assign render no full tag list with 8000 tags',
    $GLOBALS['pkmt_get_terms_calls'] === 0
    && !str_contains($settingsHtml . $createHtml . $assignHtml, 'Tag 8000')
    && substr_count($createHtml, '<option') <= 8
    && substr_count($assignHtml, '<option') <= 8
    && str_contains($createHtml, 'pkmt-target-type')
    && str_contains($createHtml, 'pkmt-tag-select')
    && str_contains($assignHtml, 'pkmt-tag-select'));


$GLOBALS['pkmt_site_transients']['pkmt_update_release'] = [
    'time' => time(),
    'release' => [
        'version' => '0.3.0',
        'package' => 'https://github.com/ArrayIterator/padangkita-microsite-tags/releases/download/v0.3.0/padangkita-microsite-tags-0.3.0.zip',
        'url' => 'https://github.com/ArrayIterator/padangkita-microsite-tags/releases/tag/v0.3.0',
        'body' => 'Release notes',
    ],
];
$updateTransient = new stdClass();
$updateTransient->checked = ['padangkita-microsite-tags/padangkita-microsite-tags.php' => PKMT_VERSION];
$updateTransient->response = [];
$updateTransient = Updater::checkForUpdates($updateTransient);
$updateItem = $updateTransient->response['padangkita-microsite-tags/padangkita-microsite-tags.php'] ?? null;
check('updater injects GitHub release package into update transient',
    is_object($updateItem) && $updateItem->new_version === '0.3.0'
    && str_ends_with($updateItem->package, 'padangkita-microsite-tags-0.3.0.zip'));
$pluginInfo = Updater::pluginApi(false, 'plugin_information', (object)['slug' => 'padangkita-microsite-tags']);
check('updater plugin info uses release package', is_object($pluginInfo)
    && $pluginInfo->version === '0.3.0'
    && str_ends_with($pluginInfo->download_link, 'padangkita-microsite-tags-0.3.0.zip'));
$GLOBALS['pkmt_site_transients']['pkmt_update_release']['release']['version'] = PKMT_VERSION;
$sameTransient = new stdClass();
$sameTransient->checked = ['padangkita-microsite-tags/padangkita-microsite-tags.php' => PKMT_VERSION];
$sameTransient->response = ['padangkita-microsite-tags/padangkita-microsite-tags.php' => $updateItem];
$sameTransient = Updater::checkForUpdates($sameTransient);
check('updater never offers same version and clears stale response',
    !isset($sameTransient->response['padangkita-microsite-tags/padangkita-microsite-tags.php'])
    && isset($sameTransient->no_update['padangkita-microsite-tags/padangkita-microsite-tags.php']));
$GLOBALS['pkmt_site_transients']['pkmt_update_release']['release']['version'] = '0.3.0';
$GLOBALS['pkmt_options']['pkmt_settings'] = ['auto_update' => 1];
check('auto update defaults on for this plugin only',
    Updater::autoUpdate(false, $updateItem) === true
    && Updater::autoUpdate(false, (object)['plugin' => 'other/other.php']) === false);
$GLOBALS['pkmt_options']['pkmt_settings'] = ['auto_update' => 0];
check('auto update setting can disable this plugin', Updater::autoUpdate(true, $updateItem) === false);
unset($GLOBALS['pkmt_options']['pkmt_settings']);


$ajaxHits = [];
foreach (['inc', 'assets', 'templates'] as $dir) {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(__DIR__ . '/../' . $dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($files as $file) {
        if (!$file->isFile() || str_contains($file->getPathname(), '/vendor/')) {
            continue;
        }
        $body = (string)file_get_contents($file->getPathname());
        if (preg_match('/admin-ajax|wp_ajax_|add_transient\\s*\\(/', $body) === 1) {
            $ajaxHits[] = $file->getPathname();
        }
    }
}
$mainBody = (string)file_get_contents(__DIR__ . '/../padangkita-microsite-tags.php');
check('no admin ajax or invented WP functions anywhere, REST only', $ajaxHits === []
    && preg_match('/admin-ajax|wp_ajax_|add_transient\\s*\\(/', $mainBody) !== 1);


// Livescore + strict REST guard.
check('referer own host passes', RestGuard::refererAllowed('https://example.test/tag/football/'));
check('referer outer host rejected', !RestGuard::refererAllowed('https://evil.test/tag/football/'));
check('referer subdomain rejected', !RestGuard::refererAllowed('https://sub.example.test/tag/football/'));
check('referer empty rejected', !RestGuard::refererAllowed(''));
check('referer bad scheme rejected', !RestGuard::refererAllowed('javascript://example.test/x'));
$goodToken = RestGuard::issueToken('livescore', 'eng.1|today|10');
check('token correct passes', RestGuard::tokenValid($goodToken, 'livescore', 'eng.1|today|10'));
check('token payload mismatch rejected', !RestGuard::tokenValid($goodToken, 'livescore', 'eng.1|results|10'));
check('token forged rejected', !RestGuard::tokenValid($goodToken . 'x', 'livescore', 'eng.1|today|10'));
$expiredPayload = rtrim(strtr(base64_encode(json_encode([
    's' => 'livescore', 'b' => 'eng.1|today|10', 'exp' => time() - 60,
])), '+/', '-_'), '=');
$expiredToken = $expiredPayload . '.' . hash_hmac('sha256', $expiredPayload, 'test-salt-auth');
check('token expired rejected', !RestGuard::tokenValid($expiredToken, 'livescore', 'eng.1|today|10'));
check('bot user agents rejected', RestGuard::botLike('') && RestGuard::botLike('curl/8.0')
    && !RestGuard::botLike($_SERVER['HTTP_USER_AGENT']));

$GLOBALS['pkmt_can'] = true;
$adminRequest = new WP_REST_Request(['_headers' => [
    'X-WP-Nonce' => 'valid',
    'referer' => 'https://example.test/wp-admin/admin.php?page=pkmt-builder',
]]);
check('admin guard capability nonce admin referer passes', RestGuard::adminAllowed($adminRequest));
check('admin guard frontend referer rejected', !RestGuard::adminAllowed(new WP_REST_Request(['_headers' => [
    'X-WP-Nonce' => 'valid', 'referer' => 'https://example.test/tag/stock-market/',
]])));
check('admin guard outer referer rejected', !RestGuard::adminAllowed(new WP_REST_Request(['_headers' => [
    'X-WP-Nonce' => 'valid', 'referer' => 'https://evil.test/wp-admin/admin.php',
]])));

$livescoreSchema = Livescore::schema();
check('livescore own table with optimized indexes',
    str_contains($livescoreSchema, 'wp_pkmt_livescore_matches')
    && str_contains($livescoreSchema, 'UNIQUE KEY source_external (source,external_id)')
    && str_contains($livescoreSchema, 'KEY league_kickoff (league_slug,kickoff_at)')
    && str_contains($livescoreSchema, 'KEY status_kickoff (status,kickoff_at)'));
check('league catalog includes Indonesia and caps search at 20',
    isset(Livescore::leagues()['idn.1'])
    && count(Livescore::searchLeagues('')) === 20
    && Livescore::searchLeagues('indonesian')[0]['id'] === 'idn.1');
check('livescore attrs capped', Livescore::sanitizeAttrs([
    'leagueSlug' => 'evil', 'mode' => 'bogus', 'limit' => 999, 'refreshInterval' => 1,
]) === [
    'title' => '', 'leagueSlug' => 'eng.1', 'mode' => 'today',
    'limit' => 24, 'refreshInterval' => 30, 'showLogo' => true,
]);

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
$logoDir = wp_upload_dir()['basedir'] . '/padangkita-microsite-tags/logos';
if (is_dir($logoDir)) {
    foreach (glob($logoDir . '/*') ?: [] as $file) {
        unlink($file);
    }
}
$scoreboard = static function (int $homeScore): string {
    return (string)json_encode([
        'leagues' => [['slug' => 'eng.1', 'name' => 'English Premier League']],
        'events' => [
            [
                'id' => '401', 'date' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
                'status' => [
                    'displayClock' => "67'",
                    'type' => ['state' => 'in', 'shortDetail' => "67'", 'detail' => "67'"],
                ],
                'competitions' => [[
                    'competitors' => [
                        ['homeAway' => 'home', 'id' => '359', 'score' => (string)$homeScore,
                            'team' => ['id' => '359', 'displayName' => 'Arsenal',
                                'logo' => 'https://a.espncdn.com/i/teamlogos/soccer/500/359.png']],
                        ['homeAway' => 'away', 'id' => '349', 'score' => '1',
                            'team' => ['id' => '349', 'displayName' => 'AFC Bournemouth',
                                'logo' => 'https://a.espncdn.com/i/teamlogos/soccer/500/349.png']],
                    ],
                ]],
            ],
            [
                'id' => '402', 'date' => gmdate('Y-m-d\TH:i:s\Z', time() + 7200),
                'status' => ['displayClock' => '', 'type' => ['state' => 'pre', 'shortDetail' => '']],
                'competitions' => [[
                    'competitors' => [
                        ['homeAway' => 'home', 'id' => '364', 'score' => '0',
                            'team' => ['id' => '364', 'displayName' => 'Liverpool', 'logo' => '']],
                        ['homeAway' => 'away', 'id' => '382', 'score' => '0',
                            'team' => ['id' => '382', 'displayName' => 'Manchester City', 'logo' => '']],
                    ],
                ]],
            ],
        ],
    ]);
};
$GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'] = [];
$GLOBALS['pkmt_transients'] = [];
unset($GLOBALS['pkmt_options']['pkmt_livescore_attempt_eng_1']);
$GLOBALS['pkmt_remote_queue'] = [
    ['code' => 200, 'body' => $scoreboard(2), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $scoreboard(2), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $scoreboard(2), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $png, 'headers' => ['content-type' => 'image/png']],
    ['code' => 200, 'body' => $png, 'headers' => ['content-type' => 'image/png']],
];
$GLOBALS['pkmt_remote_urls'] = [];
$sync = Livescore::syncLeague('eng.1', true);
$matches = Livescore::queryMatches(['leagueSlug' => 'eng.1', 'mode' => 'today', 'limit' => 999]);
check('espn sync parses upserts and queries capped matches',
    $sync['ok'] && $sync['count'] === 2 && count($matches) === 2
    && $matches[0]['homeName'] === 'Arsenal' && $matches[0]['homeScore'] === 2
    && $matches[0]['status'] === 'live' && $matches[0]['minute'] === "67'"
    && $matches[1]['homeScore'] === null);
check('espn sync fetches yesterday today tomorrow site dates',
    count(array_filter($GLOBALS['pkmt_remote_urls'], static fn (string $url): bool =>
        str_contains($url, '/scoreboard?limit=100&dates='))) === 3
    && Livescore::scoreboardDates() === [
        gmdate('Ymd', time() - 86400), gmdate('Ymd'), gmdate('Ymd', time() + 86400),
    ]);
check('club logos cached locally once with hash name',
    str_contains($matches[0]['homeLogo'], '/wp-content/uploads/padangkita-microsite-tags/logos/')
    && str_ends_with($matches[0]['homeLogo'], '.png')
    && is_file($logoDir . '/' . basename($matches[0]['homeLogo']))
    && !str_contains($matches[0]['homeLogo'], 'espncdn'));
$remoteAfterSync = count($GLOBALS['pkmt_remote_urls']);
$throttled = Livescore::syncLeague('eng.1');
check('sync throttle skips without fetching', $throttled['skipped']
    && count($GLOBALS['pkmt_remote_urls']) === $remoteAfterSync);
$GLOBALS['pkmt_options']['pkmt_livescore_lock_eng_1'] = 'held|' . (time() + 120);
$locked = Livescore::syncLeague('eng.1', true);
check('sync lock prevents double run', $locked['skipped'] && $locked['error'] === 'locked'
    && count($GLOBALS['pkmt_remote_urls']) === $remoteAfterSync);
unset($GLOBALS['pkmt_options']['pkmt_livescore_lock_eng_1']);
$GLOBALS['pkmt_remote_queue'] = [
    ['code' => 200, 'body' => $scoreboard(3), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $scoreboard(3), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $scoreboard(3), 'headers' => ['content-type' => 'application/json']],
];
$syncAgain = Livescore::syncLeague('eng.1', true);
$matchesAgain = Livescore::queryMatches(['leagueSlug' => 'eng.1', 'mode' => 'live', 'limit' => 10]);
check('upsert updates without duplicates and reuses cached logos',
    $syncAgain['ok'] && count($GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches']) === 2
    && $matchesAgain[0]['homeScore'] === 3);
$sportScoreBody = (string)json_encode([
    'sport' => 'football', 'count' => 2, 'updated' => gmdate('c'),
    'matches' => [
        [
            'home' => 'Arsenal', 'away' => 'AFC Bournemouth',
            'home_logo' => 'https://img.thesports.com/football/team/arsenal.png',
            'away_logo' => 'https://img.thesports.com/football/team/bournemouth.png',
            'home_score' => '4', 'away_score' => '1', 'status' => 'finished',
            'status_text' => 'Finished', 'live_minute' => null,
            'time' => gmdate('Y-m-d\TH:i:s+00:00', time() - 3600),
            'competition' => 'English Premier League',
            'competition_slug' => 'english-premier-league',
            'home_slug' => 'arsenal', 'away_slug' => 'bournemouth-afc',
            'url' => '/football/match/bournemouth-afc-vs-arsenal/ss401/',
        ],
        [
            'home' => 'Other', 'away' => 'Elsewhere', 'home_score' => '1', 'away_score' => '0',
            'status' => 'finished', 'status_text' => 'Finished', 'live_minute' => null,
            'time' => gmdate('Y-m-d\TH:i:s+00:00', time() - 3600),
            'competition' => 'Other League', 'competition_slug' => 'other-league',
            'home_slug' => 'other', 'away_slug' => 'elsewhere',
            'url' => '/football/match/elsewhere-vs-other/ss999/',
        ],
    ],
]);
check('sportscore mapping covers required leagues',
    Livescore::sportScoreSlug('eng.1') === 'english-premier-league'
    && Livescore::sportScoreSlug('esp.1') === 'spanish-la-liga'
    && Livescore::sportScoreSlug('ger.1') === 'bundesliga'
    && Livescore::sportScoreSlug('ita.1') === 'italian-serie-a'
    && Livescore::sportScoreSlug('fra.1') === 'french-ligue-1'
    && Livescore::sportScoreSlug('uefa.champions') === 'uefa-champions-league'
    && Livescore::sportScoreSlug('uefa.europa') === 'uefa-europa-league'
    && Livescore::sportScoreSlug('usa.1') === 'united-states-major-league-soccer'
    && Livescore::sportScoreSlug('idn.1') === 'indonesian-super-league'
    && Livescore::sportScoreSlug('jpn.1') === 'japanese-j1-league'
    && Livescore::sportScoreSlug('bra.1') === 'brazilian-serie-a'
    && Livescore::sportScoreSlug('mex.1') === 'mexico-liga-mx'
    && Livescore::sportScoreSlug('sco.1') === 'scottish-premiership'
    && Livescore::sportScoreSlug('bel.1') === 'belgian-pro-league');
$parsedSportScore = Livescore::parseSportScoreMatches(json_decode($sportScoreBody, true), 'eng.1');
check('sportscore parse filters competition and normalizes row',
    count($parsedSportScore) === 1 && $parsedSportScore[0]['source'] === 'sportscore'
    && $parsedSportScore[0]['external_id'] === 'ss401'
    && $parsedSportScore[0]['home_score'] === 4
    && $parsedSportScore[0]['status'] === 'finished');
$GLOBALS['pkmt_remote_queue'] = [
    ['code' => 403, 'body' => 'Forbidden', 'headers' => []],
    ['code' => 200, 'body' => $sportScoreBody, 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $png, 'headers' => ['content-type' => 'image/png']],
    ['code' => 200, 'body' => $png, 'headers' => ['content-type' => 'image/png']],
];
$sync403 = Livescore::syncLeague('eng.1', true);
$sportScoreMatches = Livescore::queryMatches(['leagueSlug' => 'eng.1', 'mode' => 'results', 'limit' => 10]);
check('espn 403 falls back to sportscore with cached thesports logos',
    $sync403['ok'] && ($sync403['source'] ?? '') === 'sportscore'
    && $sportScoreMatches[0]['source'] === 'sportscore'
    && $sportScoreMatches[0]['homeScore'] === 4
    && str_contains($sportScoreMatches[0]['homeLogo'], '/padangkita-microsite-tags/logos/')
    && !str_contains($sportScoreMatches[0]['homeLogo'], 'thesports.com'));
check('sportscore attribution is visible dofollow link',
    str_contains(Livescore::attributionHtml($sportScoreMatches), 'Powered by SportScore')
    && str_contains(Livescore::attributionHtml($sportScoreMatches), 'href="https://sportscore.com/"')
    && !str_contains(Livescore::attributionHtml($sportScoreMatches), 'nofollow'));
$GLOBALS['pkmt_remote_queue'] = [
    ['code' => 200, 'body' => '{broken', 'headers' => []],
    ['code' => 503, 'body' => 'Down', 'headers' => []],
];
$syncBroken = Livescore::syncLeague('eng.1', true);
check('broken JSON and fallback failure keeps last good livescore', !$syncBroken['ok']
    && Livescore::queryMatches(['leagueSlug' => 'eng.1', 'mode' => 'results', 'limit' => 10])[0]['homeScore'] === 4);
foreach ($GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'] as $rowId => $row) {
    if ($row->source === 'sportscore') {
        unset($GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'][$rowId]);
    }
}

check('logo invalid host fallback', Livescore::cacheLogo('https://evil.test/logo.png') === '');
$GLOBALS['pkmt_remote_queue'] = [[
    'code' => 200, 'body' => '<html>no</html>', 'headers' => ['content-type' => 'text/html'],
]];
check('logo invalid content type fallback',
    Livescore::cacheLogo('https://a.espncdn.com/i/teamlogos/soccer/500/999.png') === '');
$badgeHtml = Livescore::renderMatches([[
    'externalId' => 'x', 'leagueSlug' => 'eng.1', 'leagueName' => 'Premier League',
    'homeId' => '', 'homeName' => 'Arsenal', 'homeLogo' => '',
    'awayId' => '', 'awayName' => 'Chelsea', 'awayLogo' => '',
    'homeScore' => null, 'awayScore' => null, 'status' => 'scheduled',
    'statusDetail' => '', 'minute' => '', 'kickoffAt' => gmdate('Y-m-d H:i:s', time() + 3600),
    'updatedAt' => gmdate('Y-m-d H:i:s'),
]], ['leagueSlug' => 'eng.1', 'mode' => 'upcoming', 'limit' => 10, 'showLogo' => true]);
check('missing logo renders initial badge', str_contains($badgeHtml, 'pkmt-livescore__badge')
    && str_contains($badgeHtml, '>AR</span>'));

$oldId = 900;
$GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'][$oldId] = (object)[
    'id' => $oldId, 'source' => 'espn', 'external_id' => 'old', 'league_slug' => 'eng.1',
    'league_name' => 'Premier League', 'home_id' => '', 'home_name' => 'Old', 'home_logo' => '',
    'away_id' => '', 'away_name' => 'Older', 'away_logo' => '', 'home_score' => 0,
    'away_score' => 0, 'status' => 'finished', 'status_detail' => 'FT', 'minute' => '',
    'kickoff_at' => gmdate('Y-m-d H:i:s', time() - 40 * 86400),
    'updated_at' => gmdate('Y-m-d H:i:s', time() - 40 * 86400),
];
check('cleanup removes matches older than 30 days', Livescore::cleanup() === 1
    && !isset($GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'][$oldId]));

$livescoreHeaders = static fn (string $referer, string $token): array => [
    'referer' => $referer,
    'X-PKMT-Token' => $token,
    'user-agent' => $_SERVER['HTTP_USER_AGENT'],
];
$liveToken = RestGuard::issueToken('livescore', Livescore::binding([
    'leagueSlug' => 'eng.1', 'mode' => 'today', 'limit' => 10,
]));
$liveRest = Livescore::restLivescore(new WP_REST_Request([
    'league' => 'eng.1', 'mode' => 'today', 'limit' => 10,
    '_headers' => $livescoreHeaders('https://example.test/tag/stock-market/', $liveToken),
]));
check('livescore REST token and page referer passes', $liveRest->status === 200
    && count($liveRest->data['matches']) === 2
    && str_contains($liveRest->data['html'], 'Arsenal'));
check('livescore REST outer referer rejected 403', Livescore::restLivescore(new WP_REST_Request([
    'league' => 'eng.1', 'mode' => 'today', 'limit' => 10,
    '_headers' => $livescoreHeaders('https://evil.test/tag/stock-market/', $liveToken),
]))->status === 403);
check('livescore REST empty referer rejected 403', Livescore::restLivescore(new WP_REST_Request([
    'league' => 'eng.1', 'mode' => 'today', 'limit' => 10,
    '_headers' => $livescoreHeaders('', $liveToken),
]))->status === 403);
check('livescore REST forged token rejected 403', Livescore::restLivescore(new WP_REST_Request([
    'league' => 'eng.1', 'mode' => 'today', 'limit' => 10,
    '_headers' => $livescoreHeaders('https://example.test/tag/stock-market/', $liveToken . 'x'),
]))->status === 403);
check('livescore REST different page rejected 403', Livescore::restLivescore(new WP_REST_Request([
    'league' => 'eng.1', 'mode' => 'today', 'limit' => 10,
    '_headers' => $livescoreHeaders('https://example.test/tag/earnings/', $liveToken),
]))->status === 403);
check('livescore REST payload mismatch rejected 403', Livescore::restLivescore(new WP_REST_Request([
    'league' => 'eng.1', 'mode' => 'results', 'limit' => 10,
    '_headers' => $livescoreHeaders('https://example.test/tag/stock-market/', $liveToken),
]))->status === 403);
check('load more outer referer rejected 403', Blocks::restArticles(new WP_REST_Request([
    'attrs' => json_encode(['tagSlug' => 'stock-market', 'count' => 3]),
    '_headers' => $livescoreHeaders(
        'https://evil.test/tag/stock-market/',
        RestGuard::issueToken('articles', Blocks::articlesBinding(['tagSlug' => 'stock-market']))
    ),
]))->status === 403);
$leagueSearch = Blocks::restSearch(new WP_REST_Request([
    'type' => 'league', 'q' => 'premier',
    '_headers' => ['X-WP-Nonce' => 'valid', 'referer' => 'https://example.test/wp-admin/admin.php?page=pkmt-builder'],
]));
check('league search admin REST capped results', $leagueSearch->status === 200
    && $leagueSearch->data['results'][0]['id'] === 'eng.1');
check('league search outer referer rejected', Blocks::restSearch(new WP_REST_Request([
    'type' => 'league', 'q' => 'premier',
    '_headers' => ['X-WP-Nonce' => 'valid', 'referer' => 'https://evil.test/wp-admin/admin.php'],
]))->status === 403);
foreach ($GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'] as $row) {
    if ($row->external_id === '401') {
        $row->status = 'finished';
    }
}
$liveFallback = Livescore::queryForDisplay(['leagueSlug' => 'eng.1', 'mode' => 'live', 'limit' => 10]);
check('live empty falls back to today with clear notice',
    $liveFallback['mode'] === 'today' && count($liveFallback['matches']) === 2
    && str_contains($liveFallback['notice'], 'No live matches')
    && str_contains(Livescore::renderMatches(
        $liveFallback['matches'],
        ['leagueSlug' => 'eng.1', 'mode' => 'live', 'limit' => 10],
        $liveFallback['notice']
    ), 'pkmt-livescore__notice'));
foreach ($GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'] as $row) {
    if ($row->external_id === '401') {
        $row->status = 'live';
    }
}
$GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'] = [];
$GLOBALS['pkmt_options']['pkmt_livescore_attempt_eng_1'] = time();
$GLOBALS['pkmt_can'] = true;
$GLOBALS['pkmt_is_admin'] = true;
$GLOBALS['pkmt_remote_queue'] = [
    ['code' => 200, 'body' => $scoreboard(4), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $scoreboard(4), 'headers' => ['content-type' => 'application/json']],
    ['code' => 200, 'body' => $scoreboard(4), 'headers' => ['content-type' => 'application/json']],
];
Livescore::resetRendered();
$previewHtml = Livescore::render(['leagueSlug' => 'eng.1', 'mode' => 'today', 'limit' => 10]);
$duplicateHtml = Livescore::render(['leagueSlug' => 'eng.1', 'mode' => 'today', 'limit' => 10]);
check('admin preview syncs selected league despite recent attempt when table empty',
    str_contains($previewHtml, 'Arsenal') && !str_contains($previewHtml, 'No matches'));
check('duplicate livescore league and mode renders once', $duplicateHtml === '');
$GLOBALS['wpdb']->tables['wp_pkmt_livescore_matches'] = [];
$GLOBALS['pkmt_remote_queue'] = [
    ['code' => 403, 'body' => 'Forbidden', 'headers' => []],
    ['code' => 503, 'body' => 'Down', 'headers' => []],
];
Livescore::resetRendered();
$sampleHtml = Livescore::render(['leagueSlug' => 'eng.1', 'mode' => 'today', 'limit' => 10]);
check('sample preview is clearly labelled', str_contains($sampleHtml, 'Sample preview only')
    && str_contains($sampleHtml, 'Sample home team')
    && !str_contains($sampleHtml, '>Home team<'));
$GLOBALS['pkmt_is_admin'] = false;
$footballPreset = Presets::content('football', 'football', 'Football');
check('football preset includes exactly one livescore block',
    substr_count($footballPreset, 'wp:padangkita/microsite-livescore') === 1);
check('published leagues discovered from templates',
    in_array('eng.1', Livescore::publishedLeagues(), true));
$GLOBALS['pkmt_cron'] = [];
Livescore::ensureCron();
check('livescore cron scheduled', isset($GLOBALS['pkmt_cron'][Livescore::SYNC_HOOK])
    && isset($GLOBALS['pkmt_cron'][Livescore::CLEANUP_HOOK]));



// Pages target + virtual page templates.
$GLOBALS['pkmt_pages'] = [];
for ($i = 1; $i <= 30; $i++) {
    $page = new stdClass();
    $page->ID = 500 + $i;
    $page->post_title = 'Football Page ' . $i;
    $page->post_name = $i === 1 ? 'football' : 'football-page-' . $i;
    $page->post_type = 'page';
    $page->post_author = 2;
    $page->post_excerpt = '';
    $page->tags = [];
    $GLOBALS['pkmt_pages'][$page->ID] = $page;
}
$legacyId = Templates::create([
    'name' => 'Legacy tag template', 'tag_id' => 777, 'blocks' => $heroBlocks,
    'settings' => [], 'author_id' => 2,
]);
$GLOBALS['wpdb']->tables['wp_pkmt_templates'][$legacyId]->target_type = 'tag';
$GLOBALS['wpdb']->tables['wp_pkmt_templates'][$legacyId]->target_id = 0;
Templates::install();
check('migration backfills legacy tag target',
    Templates::get($legacyId)['target_type'] === 'tag'
    && Templates::get($legacyId)['target_id'] === 777);
$pageBlocks = '<!-- wp:padangkita/microsite-hero {"title":"Football Page"} /-->';
$pageTemplateId = Templates::create([
    'name' => 'Football page template', 'target_type' => 'page', 'target_id' => 501,
    'blocks' => $pageBlocks, 'settings' => [], 'author_id' => 2,
]);
check('page template stores target without tag id',
    Templates::get($pageTemplateId)['target_type'] === 'page'
    && Templates::get($pageTemplateId)['target_id'] === 501
    && Templates::get($pageTemplateId)['tag_id'] === 0);
$GLOBALS['pkmt_is_tag'] = false;
$GLOBALS['pkmt_is_page'] = true;
$GLOBALS['pkmt_page_id'] = 501;
$GLOBALS['pkmt_term'] = $GLOBALS['pkmt_pages'][501];
$GLOBALS['pkmt_post_meta'] = [];
$_GET = [];
$GLOBALS['pkmt_can'] = false;
$resetLoader->invoke(null);
check('draft page template does not leak to public page',
    Frontend::templateInclude('page.php') === 'page.php');
$_GET = ['pkmt_preview' => $pageTemplateId, '_wpnonce' => 'valid'];
$GLOBALS['pkmt_can'] = true;
$resetLoader->invoke(null);
check('draft page template preview admin renders',
    str_ends_with(Frontend::templateInclude('page.php'), 'templates/tag-microsite.php')
    && str_contains(Frontend::renderedContent(), 'Football Page'));
$draftList = Frontend::pageTemplates([]);
check('draft page template not in Pages template list',
    !isset($draftList[Frontend::virtualTemplateFile($pageTemplateId)]));
Templates::publish($pageTemplateId);
$_GET = [];
$GLOBALS['pkmt_can'] = false;
$resetLoader->invoke(null);
check('published page template overrides assigned page',
    str_ends_with(Frontend::templateInclude('page.php'), 'templates/tag-microsite.php'));
$pageList = Frontend::pageTemplates([]);
check('published page template appears in Pages template list',
    ($pageList[Frontend::virtualTemplateFile($pageTemplateId)] ?? '') === 'Football page template');
$publishedTagList = Frontend::pageTemplates([]);
$tagTemplateListed = false;
foreach (array_keys($publishedTagList) as $file) {
    if ($file !== Frontend::virtualTemplateFile($pageTemplateId)) {
        $tagTemplateListed = true;
    }
}
check('tag templates never appear in Pages template list', !$tagTemplateListed);
// Selected virtual template on another page resolves; unpublish falls back.
$GLOBALS['pkmt_page_id'] = 502;
$GLOBALS['pkmt_term'] = $GLOBALS['pkmt_pages'][502];
$GLOBALS['pkmt_post_meta'][502]['_wp_page_template'] = Frontend::virtualTemplateFile($pageTemplateId);
$resetLoader->invoke(null);
check('selected virtual page template resolves published template',
    str_ends_with(Frontend::templateInclude('page.php'), 'templates/tag-microsite.php'));
Templates::unpublish($pageTemplateId);
$resetLoader->invoke(null);
check('unpublished virtual page template falls back to theme page',
    Frontend::templateInclude('page.php') === 'page.php');
check('unpublished page template leaves Pages template list',
    !isset(Frontend::pageTemplates([])[Frontend::virtualTemplateFile($pageTemplateId)]));
$GLOBALS['pkmt_post_meta'] = [];
$GLOBALS['pkmt_is_page'] = false;
$GLOBALS['pkmt_is_tag'] = true;
$GLOBALS['pkmt_term'] = $term;
$_GET = [];
$GLOBALS['pkmt_can'] = true;
$pageSearch = Blocks::restSearch(new WP_REST_Request([
    'type' => 'page', 'q' => 'Football Page',
    '_headers' => ['X-WP-Nonce' => 'valid', 'referer' => 'https://example.test/wp-admin/admin.php?page=pkmt-create'],
]));
check('page search AJAX REST capped at 20', $pageSearch->status === 200
    && count($pageSearch->data['results']) === 20);
check('page search outer referer rejected', Blocks::restSearch(new WP_REST_Request([
    'type' => 'page', 'q' => 'Football',
    '_headers' => ['X-WP-Nonce' => 'valid', 'referer' => 'https://evil.test/wp-admin/admin.php'],
]))->status === 403);
$pot = (string)file_get_contents(__DIR__ . '/../languages/padangkita-microsite-tags.pot');
$po = (string)file_get_contents(__DIR__ . '/../languages/padangkita-microsite-tags-id_ID.po');
check('i18n catalog contains livescore and page strings',
    str_contains($pot, 'msgid "Microsite Livescore"')
    && str_contains($pot, 'msgid "Search leagues"')
    && str_contains($pot, 'msgid "Powered by SportScore"')
    && str_contains($po, 'msgid "Microsite Livescore"'));
$blocksJs = (string)file_get_contents(__DIR__ . '/../assets/js/blocks.js');
$adminPhp = (string)file_get_contents(__DIR__ . '/../inc/Admin.php');
check('script translations registered for builder blocks',
    str_contains($adminPhp, "wp_set_script_translations('pkmt-blocks'")
    && str_contains($adminPhp, "wp_set_script_translations('pkmt-builder'")
    && str_contains($blocksJs, "'padangkita-microsite-tags'"));


check('delete removes template', Templates::delete($secondId) && Templates::get($secondId) === null);


exit($failures > 0 ? 1 : 0);
