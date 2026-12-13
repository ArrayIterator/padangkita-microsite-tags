<?php
declare(strict_types=1);

// Manual live check: php tests/live-livescore.php eng.1 esp.1 idn.1
// Prefix a league with ss: to fetch the real SportScore fallback instead.
// Fetches the real provider public JSON and a real club logo, then proves
// parse, upsert and query against an in-memory table.

error_reporting(E_ALL);

$GLOBALS['options'] = [];
$GLOBALS['transients'] = [];

function sanitize_text_field(string $text): string
{
    return trim(strip_tags($text));
}
function sanitize_title(string $title): string
{
    return trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $title) ?? ''), '-');
}
function absint(mixed $value): int
{
    return abs((int)$value);
}
function esc_url_raw(string $url): string
{
    return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}
function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
function esc_attr(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
function esc_url(string $url): string
{
    return $url;
}
function ___(string $text): string
{
    return $text;
}
function __(string $text, string $domain = ''): string
{
    return $text;
}
function esc_html__(string $text, string $domain = ''): string
{
    return esc_html($text);
}
function esc_html_e(string $text, string $domain = ''): void
{
    echo esc_html($text);
}
function wp_json_encode(mixed $data): string
{
    return (string)json_encode($data);
}
function get_option(string $key, mixed $default = false): mixed
{
    return $GLOBALS['options'][$key] ?? $default;
}
function update_option(string $key, mixed $value): bool
{
    $GLOBALS['options'][$key] = $value;
    return true;
}

function add_option(string $key, mixed $value, string $deprecated = '', mixed $autoload = null): bool
{
    if (array_key_exists($key, $GLOBALS['options'])) {
        return false;
    }
    $GLOBALS['options'][$key] = $value;
    return true;
}

function delete_option(string $key): bool
{
    unset($GLOBALS['options'][$key]);
    return true;
}
function get_transient(string $key): mixed
{
    return $GLOBALS['transients'][$key] ?? false;
}
function set_transient(string $key, mixed $value, int $ttl = 0): bool
{
    $GLOBALS['transients'][$key] = $value;
    return true;
}
function delete_transient(string $key): bool
{
    unset($GLOBALS['transients'][$key]);
    return true;
}
function is_wp_error(mixed $value): bool
{
    return $value instanceof WP_Error;
}
class WP_Error
{
    public function __construct(public string $code = '', public string $message = '')
    {
    }
}
class WP_REST_Request
{
    public function __construct(private array $params = [])
    {
    }
    public function get_param(string $key): mixed
    {
        return $this->params[$key] ?? null;
    }
    public function get_header(string $key): ?string
    {
        return null;
    }
}
class WP_REST_Response
{
    public function __construct(public mixed $data, public int $status = 200)
    {
    }
}
function wp_remote_get(string $url, array $args = []): mixed
{
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => (int)($args['timeout'] ?? 6),
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json,image/png,image/jpeg,image/webp,image/gif'],
    ]);
    $raw = curl_exec($handle);
    if ($raw === false) {
        $error = curl_error($handle);
        curl_close($handle);
        return new WP_Error('http', 'Request failed: ' . $error);
    }
    $code = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $contentType = (string)curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
    $headerSize = (int)curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    curl_close($handle);
    return [
        'code' => $code,
        'body' => substr((string)$raw, $headerSize),
        'headers' => ['content-type' => $contentType],
    ];
}
function wp_remote_retrieve_response_code(mixed $response): int
{
    return is_array($response) ? (int)$response['code'] : 0;
}
function wp_remote_retrieve_body(mixed $response): string
{
    return is_array($response) ? (string)$response['body'] : '';
}
function wp_remote_retrieve_header(mixed $response, string $header): string
{
    return is_array($response) ? (string)($response['headers'][strtolower($header)] ?? '') : '';
}
function wp_upload_dir(): array
{
    $base = sys_get_temp_dir() . '/pkmt-live-uploads';
    return ['basedir' => $base, 'baseurl' => 'https://example.test/wp-content/uploads'];
}
function wp_mkdir_p(string $dir): bool
{
    return is_dir($dir) || mkdir($dir, 0775, true);
}
function wp_next_scheduled(string $hook): bool
{
    return false;
}
function wp_schedule_single_event(int $time, string $hook): bool
{
    return true;
}
function current_user_can(string $capability): bool
{
    return false;
}
function is_admin(): bool
{
    return false;
}
function wp_doing_rest(): bool
{
    return false;
}
function wp_timezone_string(): string
{
    return 'UTC';
}
function home_url(string $path = '/'): string
{
    return 'https://example.test' . $path;
}
function get_term_by(string $field, string $value, string $taxonomy): ?object
{
    return null;
}
function wp_verify_nonce(string $nonce, string $action): bool
{
    return false;
}
function wp_unslash(mixed $value): mixed
{
    return $value;
}
function wp_salt(string $scheme = 'auth'): string
{
    return 'live-check-salt';
}

class LiveWpdb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public array $rows = [];
    private int $nextId = 1;

    public function prepare(string $sql, mixed ...$args): string
    {
        foreach ($args as $arg) {
            $value = is_int($arg) ? (string)$arg : "'" . str_replace("'", "''", (string)$arg) . "'";
            $sql = preg_replace('/%[ds]/', $value, $sql, 1) ?? $sql;
        }
        return $sql;
    }

    public function get_var(string $sql): mixed
    {
        if (preg_match("/source = '([^']+)' AND external_id = '([^']+)'/", $sql, $m)) {
            foreach ($this->rows as $row) {
                if ($row->source === $m[1] && $row->external_id === $m[2]) {
                    return $row->id;
                }
            }
        }
        return null;
    }

    public function insert(string $table, array $data): int
    {
        $data['id'] = $this->nextId++;
        $this->rows[$data['id']] = (object)$data;
        return 1;
    }

    public function update(string $table, array $data, array $where): int
    {
        $id = (int)$where['id'];
        foreach ($data as $key => $value) {
            $this->rows[$id]->$key = $value;
        }
        return 1;
    }

    public function get_results(string $sql): array
    {
        $rows = array_values($this->rows);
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

    public function get_col(string $sql): array
    {
        return [];
    }

    public function query(string $sql): int
    {
        return 0;
    }
}

define('DAY_IN_SECONDS', 86400);
define('PKMT_VERSION', '0.2.0');
define('PKMT_DIR', __DIR__ . '/../');
define('PKMT_URL', 'https://example.test/wp-content/plugins/padangkita-microsite-tags/');
$GLOBALS['wpdb'] = new LiveWpdb();

require __DIR__ . '/../inc/Frontend.php';
require __DIR__ . '/../inc/RestGuard.php';
require __DIR__ . '/../inc/Livescore.php';

use Padangkita\MicrositeTags\Livescore;

$leagues = array_slice($argv, 1) ?: ['eng.1', 'esp.1', 'idn.1'];
$failed = 0;
foreach ($leagues as $league) {
    if (str_starts_with($league, 'ss:')) {
        $league = substr($league, 3);
        try {
            $rows = Livescore::fetchSportScoreLeague($league, true);
            $result = ['ok' => $rows !== [], 'count' => Livescore::upsertRows($rows), 'error' => '', 'source' => 'sportscore'];
        } catch (Throwable $error) {
            $result = ['ok' => false, 'count' => 0, 'error' => $error->getMessage(), 'source' => 'sportscore'];
        }
    } else {
        $result = Livescore::syncLeague($league, true);
    }
    $today = Livescore::queryMatches(['leagueSlug' => $league, 'mode' => 'today', 'limit' => 24]);
    $results = Livescore::queryMatches(['leagueSlug' => $league, 'mode' => 'results', 'limit' => 5]);
    $sample = $today[0] ?? $results[0] ?? null;
    echo $league . ' [' . ($result['source'] ?? 'espn') . ']: sync ok=' . ($result['ok'] ? 'yes' : 'no')
        . ' upserted=' . $result['count']
        . ' today=' . count($today)
        . ' results=' . count($results)
        . ($result['error'] !== '' ? ' error=' . $result['error'] : '')
        . PHP_EOL;
    if ($sample) {
        echo '  sample: ' . $sample['homeName'] . ' '
            . ($sample['homeScore'] ?? '-') . '-' . ($sample['awayScore'] ?? '-')
            . ' ' . $sample['awayName'] . ' [' . $sample['status'] . '] '
            . $sample['kickoffAt'] . ' UTC logo=' . ($sample['homeLogo'] ?: '(badge fallback)')
            . PHP_EOL;
    }
    if (!$result['ok'] || $result['count'] < 1) {
        $failed++;
    }
}
echo 'rows in table: ' . count($GLOBALS['wpdb']->rows) . PHP_EOL;
$logoFiles = glob(wp_upload_dir()['basedir'] . '/padangkita-microsite-tags/logos/*') ?: [];
echo 'cached logo files: ' . count($logoFiles) . PHP_EOL;
exit($failed > 0 ? 1 : 0);
