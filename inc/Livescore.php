<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

final class Livescore
{
    public const MAX_LIMIT = 24;
    public const SEARCH_LIMIT = 20;
    public const SYNC_HOOK = 'pkmt_livescore_sync';
    public const CLEANUP_HOOK = 'pkmt_livescore_cleanup';
    private const SOURCE = 'espn';
    private const SOURCE_SPORTSCORE = 'sportscore';
    private const SPORTSCORE_SEED_THROTTLE = 900;
    private const SPORTSCORE_MAX_TEAMS = 24;
    private const SYNC_THROTTLE = 50;
    private const CACHE_TTL = 20;
    private const MAX_EVENTS = 100;
    private const MAX_BODY = 2097152;
    private const LOGO_HOSTS = ['a.espncdn.com', 'img.thesports.com'];
    private const LOGO_MAX_BYTES = 262144;
    private const LOGO_MAX_PER_SYNC = 40;
    private static array $renderedKeys = [];

    public static function leagues(): array
    {
        return [
            'eng.1' => 'English Premier League',
            'eng.2' => 'English Championship',
            'eng.3' => 'English League One',
            'eng.fa' => 'English FA Cup',
            'eng.league_cup' => 'English Carabao Cup',
            'esp.1' => 'Spanish LaLiga',
            'esp.2' => 'Spanish LaLiga 2',
            'esp.copa_del_rey' => 'Spanish Copa del Rey',
            'ger.1' => 'German Bundesliga',
            'ger.2' => 'German 2. Bundesliga',
            'ger.dfb_pokal' => 'German Cup',
            'ita.1' => 'Italian Serie A',
            'ita.2' => 'Italian Serie B',
            'ita.coppa_italia' => 'Coppa Italia',
            'fra.1' => 'French Ligue 1',
            'fra.2' => 'French Ligue 2',
            'fra.coupe_de_france' => 'Coupe de France',
            'ned.1' => 'Dutch Eredivisie',
            'por.1' => 'Portuguese Primeira Liga',
            'sco.1' => 'Scottish Premiership',
            'bel.1' => 'Belgian Pro League',
            'tur.1' => 'Turkish Super Lig',
            'aut.1' => 'Austrian Bundesliga',
            'sui.1' => 'Swiss Super League',
            'den.1' => 'Danish Superliga',
            'nor.1' => 'Norwegian Eliteserien',
            'swe.1' => 'Swedish Allsvenskan',
            'uefa.champions' => 'UEFA Champions League',
            'uefa.europa' => 'UEFA Europa League',
            'uefa.europa.conf' => 'UEFA Conference League',
            'uefa.nations' => 'UEFA Nations League',
            'fifa.world' => 'FIFA World Cup',
            'usa.1' => 'MLS',
            'mex.1' => 'Mexican Liga MX',
            'bra.1' => 'Brazilian Serie A',
            'arg.1' => 'Argentine Liga Profesional',
            'idn.1' => 'Indonesian Super League',
            'jpn.1' => 'Japanese J.League',
            'aus.1' => 'Australian A-League Men',
            'tha.1' => 'Thai League 1',
            'mys.1' => 'Malaysian Super League',
            'ind.1' => 'Indian Super League',
        ];
    }

    public static function sportScoreSlug(string $leagueSlug): string
    {
        return [
            'eng.1' => 'english-premier-league',
            'esp.1' => 'spanish-la-liga',
            'ger.1' => 'bundesliga',
            'ita.1' => 'italian-serie-a',
            'fra.1' => 'french-ligue-1',
            'uefa.champions' => 'uefa-champions-league',
            'uefa.europa' => 'uefa-europa-league',
            'usa.1' => 'united-states-major-league-soccer',
            'idn.1' => 'indonesian-super-league',
            'jpn.1' => 'japanese-j1-league',
            'bra.1' => 'brazilian-serie-a',
            'mex.1' => 'mexico-liga-mx',
            'sco.1' => 'scottish-premiership',
            'bel.1' => 'belgian-pro-league',
        ][$leagueSlug] ?? '';
    }

    public static function searchLeagues(string $query): array
    {
        $query = strtolower(trim(substr($query, 0, 80)));
        $results = [];
        foreach (self::leagues() as $slug => $name) {
            if (
                $query !== ''
                && !str_contains(strtolower($name), $query)
                && !str_contains($slug, $query)
            ) {
                continue;
            }
            $results[] = ['id' => $slug, 'text' => $name];
            if (count($results) >= self::SEARCH_LIMIT) {
                break;
            }
        }
        return $results;
    }

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'pkmt_livescore_matches';
    }

    public static function schema(): string
    {
        global $wpdb;
        $charset = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : '';
        $table = self::table();
        return "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source varchar(20) NOT NULL DEFAULT 'espn',
            external_id varchar(64) NOT NULL DEFAULT '',
            league_slug varchar(64) NOT NULL DEFAULT '',
            league_name varchar(190) NOT NULL DEFAULT '',
            home_id varchar(64) NOT NULL DEFAULT '',
            home_name varchar(190) NOT NULL DEFAULT '',
            home_logo varchar(500) NOT NULL DEFAULT '',
            away_id varchar(64) NOT NULL DEFAULT '',
            away_name varchar(190) NOT NULL DEFAULT '',
            away_logo varchar(500) NOT NULL DEFAULT '',
            home_score smallint DEFAULT NULL,
            away_score smallint DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'scheduled',
            status_detail varchar(120) NOT NULL DEFAULT '',
            minute varchar(20) NOT NULL DEFAULT '',
            kickoff_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_external (source,external_id),
            KEY league_kickoff (league_slug,kickoff_at),
            KEY status_kickoff (status,kickoff_at)
        ) {$charset};";
    }

    public static function sanitizeAttrs(array $attrs): array
    {
        $league = sanitize_text_field(is_scalar($attrs['leagueSlug'] ?? null)
            ? (string)$attrs['leagueSlug'] : '');
        if (!isset(self::leagues()[$league])) {
            $league = 'eng.1';
        }
        $mode = in_array($attrs['mode'] ?? '', ['live', 'today', 'upcoming', 'results'], true)
            ? $attrs['mode'] : 'today';
        return [
            'title' => sanitize_text_field(is_scalar($attrs['title'] ?? null)
                ? (string)$attrs['title'] : ''),
            'leagueSlug' => $league,
            'mode' => $mode,
            'limit' => min(self::MAX_LIMIT, max(1, is_scalar($attrs['limit'] ?? null)
                ? (int)$attrs['limit'] : 10)),
            'refreshInterval' => min(300, max(30, is_scalar($attrs['refreshInterval'] ?? null)
                ? (int)$attrs['refreshInterval'] : 30)),
            'showLogo' => !isset($attrs['showLogo']) || !empty($attrs['showLogo']),
        ];
    }

    public static function binding(array $attrs): string
    {
        $attrs = self::sanitizeAttrs($attrs);
        return $attrs['leagueSlug'] . '|' . $attrs['mode'] . '|' . $attrs['limit'];
    }

    public static function registerBlock(): void
    {
        register_block_type('padangkita/microsite-livescore', [
            'editor_script' => 'pkmt-blocks',
            'render_callback' => [self::class, 'render'],
            'attributes' => [
                'title' => ['type' => 'string', 'default' => ''],
                'leagueSlug' => ['type' => 'string', 'default' => 'eng.1'],
                'mode' => ['type' => 'string', 'default' => 'today'],
                'limit' => ['type' => 'number', 'default' => 10],
                'refreshInterval' => ['type' => 'number', 'default' => 30],
                'showLogo' => ['type' => 'boolean', 'default' => true],
            ],
            'supports' => ['align' => ['wide', 'full'], 'multiple' => false],
        ]);
    }

    public static function registerRoutes(): void
    {
        try {
            register_rest_route('pkmt/v1', '/livescore', [
                'methods' => 'GET',
                'callback' => [self::class, 'restLivescore'],
                'permission_callback' => '__return_true',
                'args' => [
                    'league' => ['type' => 'string', 'default' => 'eng.1'],
                    'mode' => ['type' => 'string', 'default' => 'today'],
                    'limit' => ['type' => 'integer', 'default' => 10],
                ],
            ]);
        } catch (Throwable $error) {
            Frontend::logError('livescore route registration', $error);
        }
    }

    public static function schedules(array $schedules): array
    {
        $schedules['pkmt_minute'] = [
            'interval' => 60,
            'display' => __('Every minute', 'padangkita-microsite-tags'),
        ];
        return $schedules;
    }

    public static function ensureCron(): void
    {
        try {
            if (!wp_next_scheduled(self::SYNC_HOOK)) {
                wp_schedule_event(time() + 60, 'pkmt_minute', self::SYNC_HOOK);
            }
            if (!wp_next_scheduled(self::CLEANUP_HOOK)) {
                wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::CLEANUP_HOOK);
            }
        } catch (Throwable $error) {
            Frontend::logError('livescore cron schedule', $error);
        }
    }

    public static function clearCron(): void
    {
        try {
            wp_clear_scheduled_hook(self::SYNC_HOOK);
            wp_clear_scheduled_hook(self::CLEANUP_HOOK);
        } catch (Throwable) {
        }
    }

    private static function db(callable $query): mixed
    {
        global $wpdb;
        $wpdb->last_error = '';
        $result = $query();
        if ($result === false || !empty($wpdb->last_error)) {
            throw new RuntimeException(
                'Livescore database query failed'
                . (!empty($wpdb->last_error) ? ': ' . $wpdb->last_error : '.')
            );
        }
        return $result;
    }

    private static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function parseScoreboard(array $data, string $leagueSlug): array
    {
        if (!isset(self::leagues()[$leagueSlug])) {
            throw new RuntimeException('Unknown league.');
        }
        if (!isset($data['events']) || !is_array($data['events'])) {
            throw new RuntimeException('Scoreboard payload has no events list.');
        }
        $leagueName = self::leagues()[$leagueSlug];
        if (isset($data['leagues']) && is_array($data['leagues']) && $data['leagues']) {
            $league = $data['leagues'][0];
            if (!is_array($league) || (string)($league['slug'] ?? '') !== $leagueSlug) {
                throw new RuntimeException('Scoreboard league does not match the request.');
            }
            $leagueName = sanitize_text_field((string)($league['name'] ?? $leagueName)) ?: $leagueName;
        }
        $rows = [];
        foreach (array_slice($data['events'], 0, self::MAX_EVENTS) as $event) {
            $row = self::parseEvent(is_array($event) ? $event : [], $leagueSlug, $leagueName);
            if ($row !== null) {
                $rows[] = $row;
            }
        }
        if ($data['events'] && !$rows) {
            throw new RuntimeException('Scoreboard events could not be parsed.');
        }
        return $rows;
    }

    private static function parseEvent(array $event, string $leagueSlug, string $leagueName): ?array
    {
        $externalId = sanitize_text_field((string)($event['id'] ?? ''));
        $date = (string)($event['date'] ?? '');
        $competition = $event['competitions'][0] ?? null;
        if ($externalId === '' || $date === '' || !is_array($competition)) {
            return null;
        }
        try {
            $kickoff = new DateTimeImmutable($date);
        } catch (Throwable) {
            return null;
        }
        $home = null;
        $away = null;
        foreach (is_array($competition['competitors'] ?? null) ? $competition['competitors'] : [] as $competitor) {
            if (!is_array($competitor)) {
                continue;
            }
            if (($competitor['homeAway'] ?? '') === 'home') {
                $home = $competitor;
            } elseif (($competitor['homeAway'] ?? '') === 'away') {
                $away = $competitor;
            }
        }
        if ($home === null || $away === null) {
            return null;
        }
        $status = is_array($event['status'] ?? null) ? $event['status'] : [];
        if (!$status && is_array($competition['status'] ?? null)) {
            $status = $competition['status'];
        }
        $type = is_array($status['type'] ?? null) ? $status['type'] : [];
        $state = (string)($type['state'] ?? 'pre');
        $mapped = match ($state) {
            'in' => 'live',
            'post' => 'finished',
            default => 'scheduled',
        };
        $detail = sanitize_text_field((string)(
            $type['shortDetail'] ?? $type['detail'] ?? $type['description'] ?? ''
        ));
        $minute = $mapped === 'live'
            ? sanitize_text_field((string)($status['displayClock'] ?? '')) : '';
        $team = static function (array $competitor): array {
            $data = is_array($competitor['team'] ?? null) ? $competitor['team'] : [];
            $logo = esc_url_raw((string)($data['logo'] ?? ''));
            if ($logo !== '' && !str_starts_with($logo, 'https://')) {
                $logo = '';
            }
            return [
                'id' => sanitize_text_field((string)($competitor['id'] ?? $data['id'] ?? '')),
                'name' => sanitize_text_field((string)(
                    $data['displayName'] ?? $data['name'] ?? $data['shortDisplayName'] ?? ''
                )),
                'logo' => substr($logo, 0, 500),
                'score' => isset($competitor['score']) && is_numeric($competitor['score'])
                    ? (int)$competitor['score'] : null,
            ];
        };
        $homeTeam = $team($home);
        $awayTeam = $team($away);
        if ($homeTeam['name'] === '' || $awayTeam['name'] === '') {
            return null;
        }
        if ($mapped === 'scheduled') {
            $homeTeam['score'] = null;
            $awayTeam['score'] = null;
        }
        return [
            'source' => self::SOURCE,
            'external_id' => substr($externalId, 0, 64),
            'league_slug' => $leagueSlug,
            'league_name' => substr($leagueName, 0, 190),
            'home_id' => substr($homeTeam['id'], 0, 64),
            'home_name' => substr($homeTeam['name'], 0, 190),
            'home_logo' => $homeTeam['logo'],
            'away_id' => substr($awayTeam['id'], 0, 64),
            'away_name' => substr($awayTeam['name'], 0, 190),
            'away_logo' => $awayTeam['logo'],
            'home_score' => $homeTeam['score'],
            'away_score' => $awayTeam['score'],
            'status' => $mapped,
            'status_detail' => substr($detail, 0, 120),
            'minute' => substr($minute, 0, 20),
            'kickoff_at' => $kickoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'updated_at' => self::now(),
        ];
    }

    private static function siteZone(): DateTimeZone
    {
        $zoneName = function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC';
        try {
            return new DateTimeZone($zoneName ?: 'UTC');
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    public static function scoreboardDates(): array
    {
        $today = new DateTimeImmutable('today', self::siteZone());
        return [
            $today->modify('-1 day')->format('Ymd'),
            $today->format('Ymd'),
            $today->modify('+1 day')->format('Ymd'),
        ];
    }

    private static function fetchJson(string $url, string $label): array
    {
        $response = wp_remote_get($url, [
            'timeout' => 6,
            'redirection' => 2,
            'headers' => ['Accept' => 'application/json'],
        ]);
        if (is_wp_error($response)) {
            throw new RuntimeException($label . ' request failed.');
        }
        $code = (int)wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            throw new RuntimeException($label . ' request returned HTTP ' . $code . '.');
        }
        $body = (string)wp_remote_retrieve_body($response);
        if ($body === '' || strlen($body) > self::MAX_BODY) {
            throw new RuntimeException($label . ' payload size is invalid.');
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException($label . ' payload is not valid JSON.');
        }
        return $decoded;
    }

    public static function fetchLeague(string $leagueSlug): array
    {
        if (!isset(self::leagues()[$leagueSlug])) {
            throw new RuntimeException('Unknown league.');
        }
        $rows = [];
        foreach (self::scoreboardDates() as $date) {
            $url = 'https://site.api.espn.com/apis/site/v2/sports/soccer/'
                . rawurlencode($leagueSlug) . '/scoreboard?limit=' . self::MAX_EVENTS
                . '&dates=' . $date;
            $decoded = self::fetchJson($url, 'Scoreboard');
            foreach (self::parseScoreboard($decoded, $leagueSlug) as $row) {
                $rows[$row['external_id']] = $row;
            }
        }
        return array_slice(array_values($rows), 0, self::MAX_EVENTS);
    }

    public static function parseSportScoreMatches(array $data, string $leagueSlug): array
    {
        $competitionSlug = self::sportScoreSlug($leagueSlug);
        if ($competitionSlug === '' || !isset($data['matches']) || !is_array($data['matches'])) {
            throw new RuntimeException('SportScore payload has no matches list.');
        }
        $rows = [];
        foreach (array_slice($data['matches'], 0, 200) as $match) {
            if (!is_array($match) || (string)($match['competition_slug'] ?? '') !== $competitionSlug) {
                continue;
            }
            $homeName = sanitize_text_field((string)($match['home'] ?? ''));
            $awayName = sanitize_text_field((string)($match['away'] ?? ''));
            $time = (string)($match['time'] ?? '');
            if ($homeName === '' || $awayName === '' || $time === '') {
                continue;
            }
            try {
                $kickoff = new DateTimeImmutable($time);
            } catch (Throwable) {
                continue;
            }
            $statusRaw = strtolower(sanitize_text_field((string)($match['status'] ?? 'upcoming')));
            $status = match ($statusRaw) {
                'live', 'in_progress', 'inprogress', 'playing' => 'live',
                'finished', 'ended', 'full_time', 'fulltime' => 'finished',
                default => 'scheduled',
            };
            $minute = '';
            if ($status === 'live' && isset($match['live_minute']) && is_numeric($match['live_minute'])) {
                $minute = (string)(int)$match['live_minute'] . "'";
            }
            $detail = sanitize_text_field((string)($match['status_text'] ?? ''));
            if ($status === 'finished' && ($detail === '' || strtolower($detail) === 'finished')) {
                $detail = 'FT';
            }
            $urlPath = trim((string)($match['url'] ?? ''), '/');
            $externalId = $urlPath !== '' ? basename($urlPath) : '';
            if ($externalId === '') {
                $externalId = hash('sha256', implode('|', [
                    $competitionSlug, $time, $homeName, $awayName,
                ]));
            }
            $logo = static function (mixed $value): string {
                $url = esc_url_raw(is_scalar($value) ? (string)$value : '');
                return str_starts_with($url, 'https://') ? substr($url, 0, 500) : '';
            };
            $score = static fn (mixed $value): ?int => is_numeric($value) ? (int)$value : null;
            $homeScore = $status === 'scheduled' ? null : $score($match['home_score'] ?? null);
            $awayScore = $status === 'scheduled' ? null : $score($match['away_score'] ?? null);
            $rows[$externalId] = [
                'source' => self::SOURCE_SPORTSCORE,
                'external_id' => substr(sanitize_text_field($externalId), 0, 64),
                'league_slug' => $leagueSlug,
                'league_name' => substr(
                    sanitize_text_field((string)($match['competition'] ?? self::leagues()[$leagueSlug])),
                    0,
                    190
                ),
                'home_id' => substr(sanitize_text_field((string)($match['home_slug'] ?? '')), 0, 64),
                'home_name' => substr($homeName, 0, 190),
                'home_logo' => $logo($match['home_logo'] ?? ''),
                'away_id' => substr(sanitize_text_field((string)($match['away_slug'] ?? '')), 0, 64),
                'away_name' => substr($awayName, 0, 190),
                'away_logo' => $logo($match['away_logo'] ?? ''),
                'home_score' => $homeScore,
                'away_score' => $awayScore,
                'status' => $status,
                'status_detail' => substr($detail, 0, 120),
                'minute' => substr($minute, 0, 20),
                'kickoff_at' => $kickoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'updated_at' => self::now(),
            ];
        }
        return array_slice(array_values($rows), 0, self::MAX_EVENTS);
    }

    private static function nearestRows(array $rows): array
    {
        $now = time();
        $rows = array_values($rows);
        usort($rows, static function (array $a, array $b) use ($now): int {
            $aTime = strtotime($a['kickoff_at'] . ' UTC') ?: $now;
            $bTime = strtotime($b['kickoff_at'] . ' UTC') ?: $now;
            return abs($aTime - $now) <=> abs($bTime - $now);
        });
        return array_slice($rows, 0, self::MAX_EVENTS);
    }

    private static function sportScoreUrl(string $endpoint, array $params): string
    {
        $host = parse_url(home_url('/'), PHP_URL_HOST);
        $params['src'] = is_string($host) && $host !== '' ? $host : 'padangkita-microsite-tags';
        return 'https://sportscore.com/api/widget/' . $endpoint . '/?'
            . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private static function sportScoreSeedDue(string $leagueSlug): bool
    {
        $last = (int)get_option(
            'pkmt_livescore_sportscore_seed_' . str_replace('.', '_', $leagueSlug),
            0
        );
        return $last <= 0 || time() - $last >= self::SPORTSCORE_SEED_THROTTLE;
    }

    public static function fetchSportScoreLeague(string $leagueSlug, bool $allowSeed = true): array
    {
        $competitionSlug = self::sportScoreSlug($leagueSlug);
        if ($competitionSlug === '') {
            throw new RuntimeException('SportScore has no mapping for this league.');
        }
        $data = self::fetchJson(self::sportScoreUrl('matches', [
            'sport' => 'football',
            'limit' => 50,
        ]), 'SportScore');
        $rows = [];
        foreach (self::parseSportScoreMatches($data, $leagueSlug) as $row) {
            $rows[$row['external_id']] = $row;
        }
        if ($rows || !$allowSeed || !self::sportScoreSeedDue($leagueSlug)) {
            return self::nearestRows($rows);
        }
        update_option(
            'pkmt_livescore_sportscore_seed_' . str_replace('.', '_', $leagueSlug),
            time(),
            false
        );
        $standings = self::fetchJson(self::sportScoreUrl('standings', [
            'sport' => 'football',
            'slug' => $competitionSlug,
        ]), 'SportScore standings');
        if (
            (string)($standings['competition_slug'] ?? '') !== $competitionSlug
            || !isset($standings['tables']) || !is_array($standings['tables'])
        ) {
            throw new RuntimeException('SportScore standings payload is invalid.');
        }
        $teams = [];
        foreach ($standings['tables'] as $table) {
            foreach (is_array($table['rows'] ?? null) ? $table['rows'] : [] as $row) {
                $slug = sanitize_text_field((string)($row['team_slug'] ?? ''));
                if ($slug !== '') {
                    $teams[$slug] = true;
                }
                if (count($teams) >= self::SPORTSCORE_MAX_TEAMS) {
                    break 2;
                }
            }
        }
        foreach (array_keys($teams) as $teamSlug) {
            try {
                $team = self::fetchJson(self::sportScoreUrl('team', [
                    'sport' => 'football',
                    'slug' => $teamSlug,
                    'limit' => 50,
                ]), 'SportScore team');
                foreach (self::parseSportScoreMatches($team, $leagueSlug) as $row) {
                    $rows[$row['external_id']] = $row;
                }
            } catch (Throwable $error) {
                Frontend::logError('livescore SportScore team ' . $teamSlug, $error);
            }
            if (count($rows) >= self::MAX_EVENTS) {
                break;
            }
        }
        return self::nearestRows($rows);
    }


    public static function cacheLogo(string $url): string
    {
        try {
            $url = esc_url_raw(trim($url));
            if ($url === '') {
                return '';
            }
            $uploads = wp_upload_dir();
            $baseDir = rtrim((string)($uploads['basedir'] ?? ''), '/');
            $baseUrl = rtrim((string)($uploads['baseurl'] ?? ''), '/');
            if ($baseDir === '' || $baseUrl === '') {
                return '';
            }
            $localPrefix = $baseUrl . '/padangkita-microsite-tags/logos/';
            if (str_starts_with($url, $localPrefix)) {
                return substr($url, 0, 500);
            }
            $parts = parse_url($url);
            $host = strtolower((string)($parts['host'] ?? ''));
            if (
                strtolower((string)($parts['scheme'] ?? '')) !== 'https'
                || !in_array($host, self::LOGO_HOSTS, true)
            ) {
                return '';
            }
            $hash = hash('sha256', $url);
            $dir = $baseDir . '/padangkita-microsite-tags/logos';
            foreach (['png', 'jpg', 'webp', 'gif'] as $ext) {
                if (is_file($dir . '/' . $hash . '.' . $ext)) {
                    return $localPrefix . $hash . '.' . $ext;
                }
            }
            $response = wp_remote_get($url, [
                'timeout' => 5,
                'redirection' => 2,
                'limit_response_size' => self::LOGO_MAX_BYTES + 1,
                'headers' => ['Accept' => 'image/png,image/jpeg,image/webp,image/gif'],
            ]);
            if (is_wp_error($response) || (int)wp_remote_retrieve_response_code($response) !== 200) {
                return '';
            }
            $contentType = strtolower(trim(explode(
                ';',
                (string)wp_remote_retrieve_header($response, 'content-type')
            )[0]));
            $extensions = [
                'image/png' => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            if (!isset($extensions[$contentType])) {
                return '';
            }
            $body = (string)wp_remote_retrieve_body($response);
            if ($body === '' || strlen($body) > self::LOGO_MAX_BYTES) {
                return '';
            }
            $image = @getimagesizefromstring($body);
            if (
                $image === false
                || (int)($image[0] ?? 0) < 1
                || (int)($image[1] ?? 0) < 1
                || (int)$image[0] > 2048
                || (int)$image[1] > 2048
                || strtolower((string)($image['mime'] ?? '')) !== $contentType
            ) {
                return '';
            }
            if (!wp_mkdir_p($dir)) {
                return '';
            }
            $file = $dir . '/' . $hash . '.' . $extensions[$contentType];
            if (file_put_contents($file, $body, LOCK_EX) === false) {
                return '';
            }
            return $localPrefix . basename($file);
        } catch (Throwable $error) {
            Frontend::logError('livescore logo cache', $error);
            return '';
        }
    }

    private static function cacheRowLogos(array $rows): array
    {
        $cache = [];
        $downloads = 0;
        foreach ($rows as $index => $row) {
            foreach (['home_logo', 'away_logo'] as $key) {
                $url = (string)($row[$key] ?? '');
                if ($url === '') {
                    continue;
                }
                if (!array_key_exists($url, $cache)) {
                    if ($downloads >= self::LOGO_MAX_PER_SYNC) {
                        $cache[$url] = '';
                        continue;
                    }
                    $downloads++;
                    $cache[$url] = self::cacheLogo($url);
                }
                $rows[$index][$key] = $cache[$url];
            }
        }
        return $rows;
    }

    public static function upsertRows(array $rows): int
    {
        $rows = self::cacheRowLogos(array_slice($rows, 0, self::MAX_EVENTS));
        global $wpdb;
        $count = 0;
        foreach (array_slice($rows, 0, self::MAX_EVENTS) as $row) {
            $existing = self::db(static fn (): mixed => $wpdb->get_var($wpdb->prepare(
                'SELECT id FROM ' . self::table() . ' WHERE source = %s AND external_id = %s',
                $row['source'],
                $row['external_id']
            )));
            if ($existing) {
                self::db(static fn (): mixed => $wpdb->update(
                    self::table(),
                    $row,
                    ['id' => (int)$existing]
                ));
            } else {
                self::db(static fn (): mixed => $wpdb->insert(self::table(), $row));
            }
            $count++;
        }
        if ($count > 0) {
            $generation = (int)get_option('pkmt_livescore_cache_gen', 1);
            update_option('pkmt_livescore_cache_gen', $generation + 1, false);
        }
        return $count;
    }

    private static function lastAttemptKey(string $leagueSlug): string
    {
        return 'pkmt_livescore_attempt_' . str_replace('.', '_', $leagueSlug);
    }

    public static function syncDue(string $leagueSlug): bool
    {
        $last = (int)get_option(self::lastAttemptKey($leagueSlug), 0);
        return $last <= 0 || time() - $last >= self::SYNC_THROTTLE;
    }

    private static function acquireLock(string $lockKey, string $lock): bool
    {
        $value = $lock . '|' . (time() + 120);
        if (\add_option($lockKey, $value, '', false)) {
            return true;
        }
        $existing = (string)\get_option($lockKey, '');
        $expiry = (int)(explode('|', $existing)[1] ?? 0);
        if ($expiry > 0 && $expiry < time()) {
            \delete_option($lockKey);
            return \add_option($lockKey, $value, '', false);
        }
        return false;
    }

    private static function releaseLock(string $lockKey, string $lock): void
    {
        $existing = (string)\get_option($lockKey, '');
        if (str_starts_with($existing, $lock . '|')) {
            \delete_option($lockKey);
        }
    }

    public static function syncLeague(string $leagueSlug, bool $force = false): array
    {
        try {
            if (!isset(self::leagues()[$leagueSlug])) {
                return ['ok' => false, 'skipped' => true, 'count' => 0, 'error' => 'unknown league'];
            }
            if (!$force && !self::syncDue($leagueSlug)) {
                return ['ok' => true, 'skipped' => true, 'count' => 0, 'error' => ''];
            }
            $lockKey = 'pkmt_livescore_lock_' . str_replace('.', '_', $leagueSlug);
            $lock = hash('sha256', random_bytes(16));
            if (!self::acquireLock($lockKey, $lock)) {
                return ['ok' => true, 'skipped' => true, 'count' => 0, 'error' => 'locked'];
            }
            try {
                if (!$force && !self::syncDue($leagueSlug)) {
                    return ['ok' => true, 'skipped' => true, 'count' => 0, 'error' => ''];
                }
                update_option(self::lastAttemptKey($leagueSlug), time(), false);
                $source = self::SOURCE;
                try {
                    $rows = self::fetchLeague($leagueSlug);
                } catch (Throwable $espnError) {
                    if (self::sportScoreSlug($leagueSlug) === '') {
                        throw $espnError;
                    }
                    try {
                        $rows = self::fetchSportScoreLeague($leagueSlug, $force);
                    } catch (Throwable $fallbackError) {
                        Frontend::logError('livescore SportScore fallback ' . $leagueSlug, $fallbackError);
                        throw $espnError;
                    }
                    if (!$rows) {
                        throw $espnError;
                    }
                    $source = self::SOURCE_SPORTSCORE;
                    Frontend::logError('livescore ESPN fallback ' . $leagueSlug, $espnError);
                }
                $count = self::upsertRows($rows);
                update_option(
                    'pkmt_livescore_source_' . str_replace('.', '_', $leagueSlug),
                    $source,
                    false
                );
                update_option(
                    'pkmt_livescore_success_' . str_replace('.', '_', $leagueSlug),
                    time(),
                    false
                );
                return ['ok' => true, 'skipped' => false, 'count' => $count, 'error' => '', 'source' => $source];
            } finally {
                self::releaseLock($lockKey, $lock);
            }
        } catch (Throwable $error) {
            Frontend::logError('livescore sync ' . $leagueSlug, $error);
            return ['ok' => false, 'skipped' => false, 'count' => 0, 'error' => $error->getMessage()];
        }
    }

    public static function leaguesInBlocks(string $blocks): array
    {
        $leagues = [];
        if (preg_match_all('/wp:padangkita\/microsite-livescore\s+(\{.*?\})\s+\/-->/s', $blocks, $matches)) {
            foreach ($matches[1] as $json) {
                $attrs = json_decode($json, true);
                if (is_array($attrs)) {
                    $leagues[] = self::sanitizeAttrs($attrs)['leagueSlug'];
                }
            }
        }
        return array_values(array_unique($leagues));
    }

    public static function publishedLeagues(): array
    {
        global $wpdb;
        try {
            $rows = self::db(static fn (): mixed => $wpdb->get_col(
                'SELECT blocks FROM ' . Templates::table()
                . " WHERE status = 'published' ORDER BY updated_at DESC LIMIT 50"
            ));
            $leagues = [];
            foreach (is_array($rows) ? $rows : [] as $blocks) {
                $leagues = array_merge($leagues, self::leaguesInBlocks((string)$blocks));
            }
            return array_values(array_unique($leagues));
        } catch (Throwable $error) {
            Frontend::logError('livescore published leagues', $error);
            return [];
        }
    }

    public static function syncPublished(): void
    {
        try {
            foreach (self::publishedLeagues() as $league) {
                if (self::syncDue($league)) {
                    self::syncLeague($league);
                }
            }
            $lastCleanup = (int)get_option('pkmt_livescore_last_cleanup', 0);
            if (time() - $lastCleanup >= DAY_IN_SECONDS) {
                self::cleanup();
            }
        } catch (Throwable $error) {
            Frontend::logError('livescore cron sync', $error);
        }
    }

    public static function cleanup(): int
    {
        global $wpdb;
        try {
            $cutoff = gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS);
            $deleted = self::db(static fn (): mixed => $wpdb->query($wpdb->prepare(
                'DELETE FROM ' . self::table() . ' WHERE kickoff_at < %s LIMIT 500',
                $cutoff
            )));
            update_option('pkmt_livescore_last_cleanup', time(), false);
            return is_numeric($deleted) ? (int)$deleted : 0;
        } catch (Throwable $error) {
            Frontend::logError('livescore cleanup', $error);
            return 0;
        }
    }

    private static function todayBoundsUtc(): array
    {
        $start = new DateTimeImmutable('today', self::siteZone());
        $end = $start->modify('+1 day');
        $utc = new DateTimeZone('UTC');
        return [
            $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            $end->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }

    public static function queryMatches(array $attrs): array
    {
        global $wpdb;
        $attrs = self::sanitizeAttrs($attrs);
        $table = self::table();
        $now = self::now();
        [$todayStart, $todayEnd] = self::todayBoundsUtc();
        $sql = match ($attrs['mode']) {
            'live' => $wpdb->prepare(
                "SELECT * FROM {$table} WHERE league_slug = %s AND status = 'live'"
                . ' ORDER BY kickoff_at ASC LIMIT %d',
                $attrs['leagueSlug'],
                $attrs['limit']
            ),
            'upcoming' => $wpdb->prepare(
                "SELECT * FROM {$table} WHERE league_slug = %s AND status = 'scheduled'"
                . ' AND kickoff_at >= %s ORDER BY kickoff_at ASC LIMIT %d',
                $attrs['leagueSlug'],
                gmdate('Y-m-d H:i:s', time() - 3 * 3600),
                $attrs['limit']
            ),
            'results' => $wpdb->prepare(
                "SELECT * FROM {$table} WHERE league_slug = %s AND status = 'finished'"
                . ' ORDER BY kickoff_at DESC LIMIT %d',
                $attrs['leagueSlug'],
                $attrs['limit']
            ),
            default => $wpdb->prepare(
                "SELECT * FROM {$table} WHERE league_slug = %s AND kickoff_at >= %s AND kickoff_at < %s"
                . ' ORDER BY kickoff_at ASC LIMIT %d',
                $attrs['leagueSlug'],
                $todayStart,
                $todayEnd,
                $attrs['limit']
            ),
        };
        unset($now);
        $rows = self::db(static fn (): mixed => $wpdb->get_results($sql));
        $matches = [];
        foreach (is_array($rows) ? array_slice($rows, 0, self::MAX_LIMIT) : [] as $row) {
            $matches[] = self::row(is_object($row) || is_array($row) ? (array)$row : []);
        }
        return $matches;
    }

    public static function queryForDisplay(array $attrs): array
    {
        $attrs = self::sanitizeAttrs($attrs);
        $matches = self::queryMatches($attrs);
        if ($matches) {
            return ['matches' => $matches, 'notice' => '', 'mode' => $attrs['mode']];
        }
        if ($attrs['mode'] === 'live') {
            $today = self::queryMatches(array_merge($attrs, ['mode' => 'today']));
            if ($today) {
                return [
                    'matches' => $today,
                    'notice' => __('No live matches. Showing today\'s fixtures and results.', 'padangkita-microsite-tags'),
                    'mode' => 'today',
                ];
            }
        }
        if (in_array($attrs['mode'], ['live', 'today'], true)) {
            $upcoming = self::queryMatches(array_merge($attrs, ['mode' => 'upcoming']));
            if ($upcoming) {
                return [
                    'matches' => $upcoming,
                    'notice' => __('No matches today. Showing upcoming fixtures.', 'padangkita-microsite-tags'),
                    'mode' => 'upcoming',
                ];
            }
            $results = self::queryMatches(array_merge($attrs, ['mode' => 'results']));
            if ($results) {
                return [
                    'matches' => $results,
                    'notice' => __('No matches today. Showing the latest results.', 'padangkita-microsite-tags'),
                    'mode' => 'results',
                ];
            }
        }
        return ['matches' => [], 'notice' => '', 'mode' => $attrs['mode']];
    }

    private static function hasLeagueRows(string $leagueSlug): bool
    {
        global $wpdb;
        try {
            $found = self::db(static fn (): mixed => $wpdb->get_var($wpdb->prepare(
                'SELECT id FROM ' . self::table() . ' WHERE league_slug = %s LIMIT 1',
                $leagueSlug
            )));
            return !empty($found);
        } catch (Throwable $error) {
            Frontend::logError('livescore row check', $error);
            return false;
        }
    }

    public static function resetRendered(): void
    {
        self::$renderedKeys = [];
    }

    private static function row(array $data): array
    {
        return [
            'externalId' => (string)($data['external_id'] ?? ''),
            'source' => (string)($data['source'] ?? self::SOURCE),
            'leagueSlug' => (string)($data['league_slug'] ?? ''),
            'leagueName' => (string)($data['league_name'] ?? ''),
            'homeId' => (string)($data['home_id'] ?? ''),
            'homeName' => (string)($data['home_name'] ?? ''),
            'homeLogo' => (string)($data['home_logo'] ?? ''),
            'awayId' => (string)($data['away_id'] ?? ''),
            'awayName' => (string)($data['away_name'] ?? ''),
            'awayLogo' => (string)($data['away_logo'] ?? ''),
            'homeScore' => isset($data['home_score']) && $data['home_score'] !== null
                ? (int)$data['home_score'] : null,
            'awayScore' => isset($data['away_score']) && $data['away_score'] !== null
                ? (int)$data['away_score'] : null,
            'status' => in_array($data['status'] ?? '', ['scheduled', 'live', 'finished'], true)
                ? $data['status'] : 'scheduled',
            'statusDetail' => (string)($data['status_detail'] ?? ''),
            'minute' => (string)($data['minute'] ?? ''),
            'kickoffAt' => (string)($data['kickoff_at'] ?? ''),
            'updatedAt' => (string)($data['updated_at'] ?? ''),
        ];
    }

    private static function sampleMatches(array $attrs): array
    {
        $league = self::leagues()[$attrs['leagueSlug']];
        return [
            self::row([
                'external_id' => 'sample-1', 'league_slug' => $attrs['leagueSlug'],
                'league_name' => $league, 'home_name' => __('Sample home team', 'padangkita-microsite-tags'),
                'away_name' => __('Sample away team', 'padangkita-microsite-tags'),
                'home_score' => 2, 'away_score' => 1, 'status' => 'live',
                'status_detail' => "67'", 'minute' => "67'",
                'kickoff_at' => gmdate('Y-m-d H:i:s', time() - 4020),
                'updated_at' => self::now(),
            ]),
            self::row([
                'external_id' => 'sample-2', 'league_slug' => $attrs['leagueSlug'],
                'league_name' => $league, 'home_name' => __('Sample next home', 'padangkita-microsite-tags'),
                'away_name' => __('Sample next away', 'padangkita-microsite-tags'),
                'home_score' => null, 'away_score' => null, 'status' => 'scheduled',
                'status_detail' => '', 'minute' => '',
                'kickoff_at' => gmdate('Y-m-d H:i:s', time() + 7200),
                'updated_at' => self::now(),
            ]),
        ];
    }

    private static function isEditorPreview(): bool
    {
        try {
            return current_user_can('manage_options')
                && (
                    (function_exists('is_admin') && is_admin())
                    || (function_exists('wp_doing_rest') && wp_doing_rest())
                    || Frontend::isPreview()
                );
        } catch (Throwable) {
            return false;
        }
    }

    public static function render(array $attrs): string
    {
        try {
            return self::renderInner(self::sanitizeAttrs($attrs));
        } catch (Throwable $error) {
            Frontend::logError('livescore block', $error);
            if (self::isEditorPreview()) {
                return '<div class="pkmt-preview-error" role="alert"><p>'
                    . esc_html__('Livescore could not be rendered. Check its settings.', 'padangkita-microsite-tags')
                    . '</p></div>';
            }
            throw $error;
        }
    }

    private static function renderInner(array $attrs): string
    {
        $editor = self::isEditorPreview();
        $renderKey = $attrs['leagueSlug'] . '|' . $attrs['mode'];
        if (isset(self::$renderedKeys[$renderKey])) {
            return '';
        }
        self::$renderedKeys[$renderKey] = true;
        $hasRows = self::hasLeagueRows($attrs['leagueSlug']);
        if ($editor && (!$hasRows || self::syncDue($attrs['leagueSlug']))) {
            self::syncLeague($attrs['leagueSlug'], !$hasRows);
        } elseif (self::syncDue($attrs['leagueSlug'])) {
            try {
                if (!wp_next_scheduled(self::SYNC_HOOK)) {
                    wp_schedule_single_event(time(), self::SYNC_HOOK);
                }
            } catch (Throwable $error) {
                Frontend::logError('livescore sync schedule', $error);
            }
        }
        $matches = [];
        $notice = '';
        try {
            $display = self::queryForDisplay($attrs);
            $matches = $display['matches'];
            $notice = $display['notice'];
        } catch (Throwable $error) {
            Frontend::logError('livescore query', $error);
            if (!$editor) {
                $matches = [];
            }
        }
        if (!$matches && $editor) {
            $matches = self::sampleMatches($attrs);
            $notice = __('Sample preview only - live scores could not be loaded yet.', 'padangkita-microsite-tags');
        }
        $title = $attrs['title'] !== '' ? $attrs['title'] : self::leagues()[$attrs['leagueSlug']];
        $updated = '';
        foreach ($matches as $match) {
            if ($match['updatedAt'] > $updated) {
                $updated = $match['updatedAt'];
            }
        }
        ob_start();
        ?>
        <section class="pkmt-livescore" data-pkmt-livescore
                 data-league="<?php echo esc_attr($attrs['leagueSlug']); ?>"
                 data-mode="<?php echo esc_attr($attrs['mode']); ?>"
                 data-limit="<?php echo esc_attr((string)$attrs['limit']); ?>"
                 data-refresh="<?php echo esc_attr((string)$attrs['refreshInterval']); ?>"
                 data-show-logo="<?php echo $attrs['showLogo'] ? '1' : '0'; ?>"
                 data-token="<?php echo esc_attr(RestGuard::issueToken('livescore', self::binding($attrs))); ?>">
            <div class="pkmt-livescore__head">
                <h2 class="pkmt-livescore__title"><?php echo esc_html($title); ?></h2>
                <?php if ($attrs['mode'] === 'live') : ?>
                    <span class="pkmt-livescore__live"><?php esc_html_e('Live', 'padangkita-microsite-tags'); ?></span>
                <?php endif; ?>
            </div>
            <div class="pkmt-livescore__items" data-pkmt-livescore-items>
                <?php echo self::renderMatches($matches, $attrs, $notice); ?>
            </div>
            <p class="pkmt-livescore__foot">
                <span data-pkmt-livescore-updated>
                    <?php if ($updated !== '') : ?>
                        <?php echo esc_html(sprintf(
                            /* translators: %s: update time in UTC */
                            __('Updated %s UTC', 'padangkita-microsite-tags'),
                            $updated
                        )); ?>
                    <?php endif; ?>
                </span>
                <span data-pkmt-livescore-attribution><?php echo self::attributionHtml($matches); ?></span>
            </p>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    public static function attributionHtml(array $matches): string
    {
        foreach ($matches as $match) {
            if (($match['source'] ?? '') === self::SOURCE_SPORTSCORE) {
                return '<a href="https://sportscore.com/" target="_blank" rel="noopener">'
                    . esc_html__('Powered by SportScore', 'padangkita-microsite-tags')
                    . '</a>';
            }
        }
        return esc_html__('Scores: ESPN', 'padangkita-microsite-tags');
    }

    public static function renderMatches(array $matches, array $attrs, string $notice = ''): string
    {
        $attrs = self::sanitizeAttrs($attrs);
        if (!$matches) {
            return '<p class="pkmt-livescore__empty">'
                . esc_html__('No matches to show right now.', 'padangkita-microsite-tags')
                . '</p>';
        }
        $html = $notice !== ''
            ? '<p class="pkmt-livescore__notice">' . esc_html($notice) . '</p>' : '';
        foreach (array_slice($matches, 0, self::MAX_LIMIT) as $match) {
            $status = $match['status'] === 'live'
                ? ($match['minute'] !== '' ? $match['minute'] : __('Live', 'padangkita-microsite-tags'))
                : ($match['status'] === 'finished'
                    ? ($match['statusDetail'] !== '' ? $match['statusDetail'] : 'FT')
                    : gmdate('H:i', strtotime($match['kickoffAt'] . ' UTC') ?: time()));
            $score = $match['homeScore'] === null || $match['awayScore'] === null
                ? '- : -' : $match['homeScore'] . ' - ' . $match['awayScore'];
            $logo = static function (string $url, string $name) use ($attrs): string {
                if (!$attrs['showLogo'] || $url === '') {
                    return '<span class="pkmt-livescore__badge" aria-hidden="true">'
                        . esc_html(strtoupper(mb_substr(preg_replace('/[^A-Za-z ]/', '', $name) ?: $name, 0, 2))) . '</span>';
                }
                return '<img class="pkmt-livescore__logo" src="' . esc_url($url)
                    . '" alt="" loading="lazy" width="28" height="28">';
            };
            $html .= '<article class="pkmt-livescore__match pkmt-livescore__match--'
                . esc_attr($match['status']) . '" data-external-id="'
                . esc_attr($match['externalId']) . '">'
                . '<span class="pkmt-livescore__status" data-kickoff="'
                . esc_attr($match['kickoffAt']) . '">' . esc_html($status) . '</span>'
                . '<span class="pkmt-livescore__team pkmt-livescore__team--home">'
                . $logo($match['homeLogo'], $match['homeName'])
                . '<span>' . esc_html($match['homeName']) . '</span></span>'
                . '<strong class="pkmt-livescore__score">' . esc_html($score) . '</strong>'
                . '<span class="pkmt-livescore__team pkmt-livescore__team--away">'
                . '<span>' . esc_html($match['awayName']) . '</span>'
                . $logo($match['awayLogo'], $match['awayName']) . '</span>'
                . '</article>';
        }
        return $html;
    }

    public static function restLivescore(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $attrs = self::sanitizeAttrs([
                'leagueSlug' => (string)$request->get_param('league'),
                'mode' => (string)$request->get_param('mode'),
                'limit' => (int)$request->get_param('limit'),
                'showLogo' => (string)$request->get_param('showLogo') !== '0',
            ]);
            $allowed = RestGuard::publicAllowed(
                $request,
                'livescore',
                self::binding($attrs),
                static fn (string $blocks): bool => in_array(
                    $attrs['leagueSlug'],
                    self::leaguesInBlocks($blocks),
                    true
                ),
                120
            );
            if (!$allowed) {
                return RestGuard::forbiddenResponse(['matches' => [], 'html' => '', 'updatedAt' => '']);
            }
            if (self::syncDue($attrs['leagueSlug'])) {
                try {
                    if (!wp_next_scheduled(self::SYNC_HOOK)) {
                        wp_schedule_single_event(time(), self::SYNC_HOOK);
                    }
                } catch (Throwable $error) {
                    Frontend::logError('livescore sync schedule', $error);
                }
            }
            $generation = (int)get_option('pkmt_livescore_cache_gen', 1);
            $key = 'pkmt_livescore_' . hash('sha256', implode('|', [
                $generation, $attrs['leagueSlug'], $attrs['mode'], $attrs['limit'],
                $attrs['showLogo'] ? '1' : '0',
            ]));
            $cached = get_transient($key);
            if (is_array($cached) && isset($cached['matches'], $cached['html'])) {
                return new WP_REST_Response($cached);
            }
            $display = self::queryForDisplay($attrs);
            $matches = $display['matches'];
            $updated = '';
            foreach ($matches as $match) {
                if ($match['updatedAt'] > $updated) {
                    $updated = $match['updatedAt'];
                }
            }
            $data = [
                'matches' => $matches,
                'html' => self::renderMatches($matches, $attrs, $display['notice']),
                'notice' => $display['notice'],
                'attributionHtml' => self::attributionHtml($matches),
                'updatedAt' => $updated,
                'league' => $attrs['leagueSlug'],
                'mode' => $attrs['mode'],
            ];
            set_transient($key, $data, self::CACHE_TTL);
            return new WP_REST_Response($data);
        } catch (Throwable $error) {
            Frontend::logError('livescore REST', $error);
            return new WP_REST_Response(['matches' => [], 'html' => '', 'updatedAt' => '']);
        }
    }
}
