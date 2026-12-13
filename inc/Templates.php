<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use RuntimeException;
use Throwable;

final class Templates
{
    public const DB_VERSION = '3';

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'pkmt_templates';
    }

    public static function revisionsTable(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'pkmt_template_revisions';
    }

    public static function schema(): array
    {
        global $wpdb;
        $charset = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : '';
        $templates = self::table();
        $revisions = self::revisionsTable();
        return [
            "CREATE TABLE {$templates} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(190) NOT NULL DEFAULT '',
                tag_id bigint(20) unsigned NOT NULL DEFAULT 0,
                target_type varchar(20) NOT NULL DEFAULT 'tag',
                target_id bigint(20) unsigned NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'draft',
                blocks longtext NOT NULL,
                settings longtext NOT NULL,
                author_id bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                published_at datetime DEFAULT NULL,
                PRIMARY KEY  (id),
                KEY tag_status (tag_id,status),
                KEY target_status (target_type,target_id,status),
                KEY status_updated (status,updated_at),
                KEY author_id (author_id)
            ) {$charset};",
            "CREATE TABLE {$revisions} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                template_id bigint(20) unsigned NOT NULL,
                name varchar(190) NOT NULL DEFAULT '',
                tag_id bigint(20) unsigned NOT NULL DEFAULT 0,
                target_type varchar(20) NOT NULL DEFAULT 'tag',
                target_id bigint(20) unsigned NOT NULL DEFAULT 0,
                blocks longtext NOT NULL,
                settings longtext NOT NULL,
                author_id bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY template_created (template_id,created_at)
            ) {$charset};",
            Livescore::schema(),
        ];
    }

    public static function install(): bool
    {
        try {
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
            foreach (self::schema() as $sql) {
                dbDelta($sql);
            }
            if (!self::tablesExist()) {
                throw new RuntimeException('Microsite template tables could not be created.');
            }
            global $wpdb;
            self::db(static fn (): mixed => $wpdb->query(
                'UPDATE ' . self::table()
                . " SET target_type = 'tag', target_id = tag_id WHERE target_id = 0 AND tag_id > 0"
            ));
            self::db(static fn (): mixed => $wpdb->query(
                'UPDATE ' . self::revisionsTable()
                . " SET target_type = 'tag', target_id = tag_id WHERE target_id = 0 AND tag_id > 0"
            ));
            update_option('pkmt_db_version', self::DB_VERSION);
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template table install', $error);
            return false;
        }
    }

    public static function maybeInstall(): void
    {
        try {
            if ((string)get_option('pkmt_db_version', '') !== self::DB_VERSION) {
                self::install();
            }
        } catch (Throwable $error) {
            Frontend::logError('template table check', $error);
        }
    }

    public static function tablesExist(): bool
    {
        global $wpdb;
        try {
            foreach ([self::table(), self::revisionsTable(), Livescore::table()] as $table) {
                $found = self::db(static fn (): mixed => $wpdb->get_var(
                    $wpdb->prepare('SHOW TABLES LIKE %s', $table)
                ));
                if ($found !== $table) {
                    return false;
                }
            }
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template table lookup', $error);
            return false;
        }
    }

    private static function db(callable $query): mixed
    {
        global $wpdb;
        try {
            $wpdb->last_error = '';
            $result = $query();
            if ($result === false || !empty($wpdb->last_error)) {
                throw new RuntimeException(
                    'Database query failed' . (!empty($wpdb->last_error) ? ': ' . $wpdb->last_error : '.')
                );
            }
            return $result;
        } catch (Throwable $error) {
            throw $error instanceof RuntimeException
                ? $error
                : new RuntimeException('Database query failed: ' . $error->getMessage(), 0, $error);
        }
    }

    private static function now(): string
    {
        return function_exists('current_time') ? (string)current_time('mysql', true) : gmdate('Y-m-d H:i:s');
    }

    public static function sanitizeBlocks(string $blocks): string
    {
        try {
            if (!function_exists('parse_blocks') || !function_exists('serialize_blocks')) {
                throw new RuntimeException('Block parser is unavailable.');
            }
            $parsed = parse_blocks($blocks);
            if (!is_array($parsed)) {
                throw new RuntimeException('Block content could not be parsed.');
            }
            $clean = self::filterBlocks($parsed);
            if (!$clean) {
                return '';
            }
            return trim((string)serialize_blocks($clean));
        } catch (Throwable $error) {
            Frontend::logError('block sanitize', $error);
            return '';
        }
    }

    private static function filterBlocks(array $blocks): array
    {
        $allowed = Plugin::allowedBlockNames();
        $clean = [];
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $name = $block['blockName'] ?? null;
            if ($name === null) {
                $html = trim((string)($block['innerHTML'] ?? ''));
                if ($html !== '') {
                    $block['innerHTML'] = wp_kses_post($html);
                    $block['innerContent'] = [$block['innerHTML']];
                    $clean[] = $block;
                }
                continue;
            }
            if (!in_array($name, $allowed, true)) {
                continue;
            }
            if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                $block['innerBlocks'] = self::filterBlocks($block['innerBlocks']);
            }
            $clean[] = $block;
        }
        return $clean;
    }

    private static function row(mixed $row): ?array
    {
        if (!is_object($row) && !is_array($row)) {
            return null;
        }
        $data = (array)$row;
        $settings = json_decode((string)($data['settings'] ?? ''), true);
        return [
            'id' => (int)($data['id'] ?? 0),
            'name' => (string)($data['name'] ?? ''),
            'tag_id' => (int)($data['tag_id'] ?? 0),
            'target_type' => in_array($data['target_type'] ?? '', ['tag', 'page'], true)
                ? $data['target_type'] : 'tag',
            'target_id' => (int)($data['target_id'] ?? 0) > 0
                ? (int)$data['target_id'] : (int)($data['tag_id'] ?? 0),
            'status' => in_array($data['status'] ?? '', ['draft', 'published'], true)
                ? $data['status'] : 'draft',
            'blocks' => (string)($data['blocks'] ?? ''),
            'settings' => Plugin::sanitizeTemplateSettings(is_array($settings) ? $settings : []),
            'author_id' => (int)($data['author_id'] ?? 0),
            'created_at' => (string)($data['created_at'] ?? ''),
            'updated_at' => (string)($data['updated_at'] ?? ''),
            'published_at' => $data['published_at'] ?? null,
        ];
    }

    private static function data(array $input, bool $creating): ?array
    {
        $blocks = self::sanitizeBlocks((string)($input['blocks'] ?? ''));
        if ($blocks === '') {
            return null;
        }
        $settings = Plugin::sanitizeTemplateSettings(
            is_array($input['settings'] ?? null) ? $input['settings'] : []
        );
        $now = self::now();
        $targetType = in_array($input['target_type'] ?? '', ['tag', 'page'], true)
            ? $input['target_type'] : 'tag';
        $targetId = absint($input['target_id'] ?? 0);
        if ($targetId <= 0 && $targetType === 'tag') {
            $targetId = absint($input['tag_id'] ?? 0);
        }
        $data = [
            'name' => sanitize_text_field((string)($input['name'] ?? '')),
            'tag_id' => $targetType === 'tag' ? $targetId : 0,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'status' => 'draft',
            'blocks' => $blocks,
            'settings' => (string)wp_json_encode($settings),
            'author_id' => absint($input['author_id'] ?? (function_exists('get_current_user_id') ? get_current_user_id() : 0)),
            'updated_at' => $now,
        ];
        if ($creating) {
            $data['created_at'] = $now;
            $data['published_at'] = null;
        }
        return $data;
    }

    public static function create(array $input): ?int
    {
        global $wpdb;
        try {
            $data = self::data($input, true);
            if ($data === null) {
                return null;
            }
            self::db(static fn (): mixed => $wpdb->insert(self::table(), $data));
            $id = (int)$wpdb->insert_id;
            return $id > 0 ? $id : null;
        } catch (Throwable $error) {
            Frontend::logError('template create', $error);
            return null;
        }
    }

    public static function get(int $id): ?array
    {
        global $wpdb;
        try {
            if ($id <= 0) {
                return null;
            }
            $row = self::db(static fn (): mixed => $wpdb->get_row(
                $wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id)
            ));
            return self::row($row);
        } catch (Throwable $error) {
            Frontend::logError('template load', $error);
            return null;
        }
    }

    public static function publishedForTarget(string $targetType, int $targetId): ?array
    {
        global $wpdb;
        try {
            $targetType = in_array($targetType, ['tag', 'page'], true) ? $targetType : 'tag';
            if ($targetId <= 0) {
                return null;
            }
            $row = self::db(static fn (): mixed => $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM ' . self::table()
                . " WHERE target_type = %s AND target_id = %d AND status = 'published'"
                . ' ORDER BY published_at DESC, id DESC LIMIT 1',
                $targetType,
                $targetId
            )));
            $template = self::row($row);
            if ($template === null && $targetType === 'tag') {
                $row = self::db(static fn (): mixed => $wpdb->get_row($wpdb->prepare(
                    'SELECT * FROM ' . self::table()
                    . " WHERE tag_id = %d AND status = 'published' ORDER BY published_at DESC, id DESC LIMIT 1",
                    $targetId
                )));
                $template = self::row($row);
            }
            return $template;
        } catch (Throwable $error) {
            Frontend::logError('published template lookup', $error);
            return null;
        }
    }

    public static function publishedForTerm(int $termId): ?array
    {
        return self::publishedForTarget('tag', $termId);
    }

    public static function publishedPageTemplates(): array
    {
        global $wpdb;
        try {
            $rows = self::db(static fn (): mixed => $wpdb->get_results(
                'SELECT id, name, tag_id, target_type, target_id, status, author_id,'
                . ' created_at, updated_at, published_at FROM ' . self::table()
                . " WHERE target_type = 'page' AND status = 'published'"
                . ' ORDER BY name ASC, id DESC LIMIT 50'
            ));
            if (!is_array($rows)) {
                return [];
            }
            return array_values(array_filter(array_map(
                static fn (mixed $row): ?array => self::row($row),
                $rows
            )));
        } catch (Throwable $error) {
            Frontend::logError('published page template list', $error);
            return [];
        }
    }

    public static function all(): array
    {
        global $wpdb;
        try {
            $rows = self::db(static fn (): mixed => $wpdb->get_results(
                'SELECT id, name, tag_id, target_type, target_id, status, author_id, created_at, updated_at, published_at FROM ' . self::table()
                . ' ORDER BY updated_at DESC, id DESC LIMIT 50'
            ));
            if (!is_array($rows)) {
                return [];
            }
            return array_values(array_filter(array_map(
                static fn (mixed $row): ?array => self::row($row),
                $rows
            )));
        } catch (Throwable $error) {
            Frontend::logError('template list', $error);
            return [];
        }
    }

    private static function saveRevision(array $template): void
    {
        global $wpdb;
        self::db(static fn (): mixed => $wpdb->insert(self::revisionsTable(), [
            'template_id' => $template['id'],
            'name' => $template['name'],
            'tag_id' => $template['tag_id'],
            'target_type' => $template['target_type'],
            'target_id' => $template['target_id'],
            'blocks' => $template['blocks'],
            'settings' => (string)wp_json_encode($template['settings']),
            'author_id' => function_exists('get_current_user_id') ? get_current_user_id() : $template['author_id'],
            'created_at' => self::now(),
        ]));
        $ids = self::db(static fn (): mixed => $wpdb->get_col($wpdb->prepare(
            'SELECT id FROM ' . self::revisionsTable()
            . ' WHERE template_id = %d ORDER BY created_at DESC, id DESC LIMIT 100 OFFSET 20',
            $template['id']
        )));
        foreach (is_array($ids) ? $ids : [] as $revisionId) {
            self::db(static fn (): mixed => $wpdb->delete(
                self::revisionsTable(),
                ['id' => (int)$revisionId],
                ['%d']
            ));
        }
    }

    public static function update(int $id, array $input): bool
    {
        global $wpdb;
        try {
            $current = self::get($id);
            if ($current === null) {
                return false;
            }
            $data = self::data(array_merge($input, ['author_id' => $current['author_id']]), false);
            if ($data === null) {
                return false;
            }
            unset($data['status']);
            self::db(static fn (): mixed => $wpdb->query('START TRANSACTION'));
            try {
                self::saveRevision($current);
                self::db(static fn (): mixed => $wpdb->update(self::table(), $data, ['id' => $id]));
                self::db(static fn (): mixed => $wpdb->query('COMMIT'));
            } catch (Throwable $error) {
                try {
                    $wpdb->query('ROLLBACK');
                } catch (Throwable) {
                }
                throw $error;
            }
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template update', $error);
            return false;
        }
    }

    public static function assign(int $id, int $termId, string $targetType = 'tag'): bool
    {
        global $wpdb;
        try {
            $current = self::get($id);
            if ($current === null) {
                return false;
            }
            $targetType = in_array($targetType, ['tag', 'page'], true) ? $targetType : 'tag';
            self::db(static fn (): mixed => $wpdb->query('START TRANSACTION'));
            try {
                if ($current['status'] === 'published' && $termId > 0) {
                    self::db(static fn (): mixed => $wpdb->query($wpdb->prepare(
                        'UPDATE ' . self::table()
                        . " SET status = 'draft', updated_at = %s"
                        . " WHERE target_type = %s AND target_id = %d AND status = 'published' AND id <> %d",
                        self::now(),
                        $targetType,
                        $termId,
                        $id
                    )));
                }
                self::db(static fn (): mixed => $wpdb->update(
                    self::table(),
                    [
                        'tag_id' => $targetType === 'tag' ? $termId : 0,
                        'target_type' => $targetType,
                        'target_id' => $termId,
                        'updated_at' => self::now(),
                    ],
                    ['id' => $id]
                ));
                self::db(static fn (): mixed => $wpdb->query('COMMIT'));
            } catch (Throwable $error) {
                try {
                    $wpdb->query('ROLLBACK');
                } catch (Throwable) {
                }
                throw $error;
            }
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template assignment', $error);
            return false;
        }
    }

    public static function publish(int $id): bool
    {
        global $wpdb;
        try {
            $current = self::get($id);
            if ($current === null || $current['target_id'] <= 0 || trim($current['blocks']) === '') {
                return false;
            }
            $now = self::now();
            self::db(static fn (): mixed => $wpdb->query('START TRANSACTION'));
            try {
                self::db(static fn (): mixed => $wpdb->query($wpdb->prepare(
                    'UPDATE ' . self::table()
                    . " SET status = 'draft', updated_at = %s"
                    . " WHERE target_type = %s AND target_id = %d AND status = 'published' AND id <> %d",
                    $now,
                    $current['target_type'],
                    $current['target_id'],
                    $id
                )));
                self::db(static fn (): mixed => $wpdb->update(self::table(), [
                    'status' => 'published',
                    'published_at' => $now,
                    'updated_at' => $now,
                ], ['id' => $id]));
                self::db(static fn (): mixed => $wpdb->query('COMMIT'));
            } catch (Throwable $error) {
                try {
                    $wpdb->query('ROLLBACK');
                } catch (Throwable) {
                }
                throw $error;
            }
            foreach (Livescore::leaguesInBlocks((string)$current['blocks']) as $league) {
                Livescore::syncLeague($league);
            }
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template publish', $error);
            return false;
        }
    }

    public static function unpublish(int $id): bool
    {
        global $wpdb;
        try {
            if (self::get($id) === null) {
                return false;
            }
            self::db(static fn (): mixed => $wpdb->update(self::table(), [
                'status' => 'draft',
                'updated_at' => self::now(),
            ], ['id' => $id]));
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template unpublish', $error);
            return false;
        }
    }

    public static function rollback(int $id): bool
    {
        global $wpdb;
        try {
            $current = self::get($id);
            if ($current === null) {
                return false;
            }
            $revision = self::db(static fn (): mixed => $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM ' . self::revisionsTable()
                . ' WHERE template_id = %d ORDER BY created_at DESC, id DESC LIMIT 1',
                $id
            )));
            if (!is_object($revision) && !is_array($revision)) {
                return false;
            }
            $revision = (array)$revision;
            $blocks = self::sanitizeBlocks((string)($revision['blocks'] ?? ''));
            if ($blocks === '') {
                return false;
            }
            $settings = json_decode((string)($revision['settings'] ?? ''), true);
            self::db(static fn (): mixed => $wpdb->query('START TRANSACTION'));
            try {
                self::saveRevision($current);
                self::db(static fn (): mixed => $wpdb->update(self::table(), [
                    'name' => sanitize_text_field((string)($revision['name'] ?? $current['name'])),
                    'tag_id' => absint($revision['tag_id'] ?? $current['tag_id']),
                    'target_type' => in_array($revision['target_type'] ?? '', ['tag', 'page'], true)
                        ? $revision['target_type'] : $current['target_type'],
                    'target_id' => absint($revision['target_id'] ?? $current['target_id']),
                    'status' => 'draft',
                    'blocks' => $blocks,
                    'settings' => (string)wp_json_encode(
                        Plugin::sanitizeTemplateSettings(is_array($settings) ? $settings : [])
                    ),
                    'updated_at' => self::now(),
                ], ['id' => $id]));
                self::db(static fn (): mixed => $wpdb->delete(
                    self::revisionsTable(),
                    ['id' => (int)$revision['id']],
                    ['%d']
                ));
                self::db(static fn (): mixed => $wpdb->query('COMMIT'));
            } catch (Throwable $error) {
                try {
                    $wpdb->query('ROLLBACK');
                } catch (Throwable) {
                }
                throw $error;
            }
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template rollback', $error);
            return false;
        }
    }

    public static function delete(int $id): bool
    {
        global $wpdb;
        try {
            if (self::get($id) === null) {
                return false;
            }
            self::db(static fn (): mixed => $wpdb->query('START TRANSACTION'));
            try {
                self::db(static fn (): mixed => $wpdb->delete(
                    self::revisionsTable(),
                    ['template_id' => $id],
                    ['%d']
                ));
                self::db(static fn (): mixed => $wpdb->delete(self::table(), ['id' => $id], ['%d']));
                self::db(static fn (): mixed => $wpdb->query('COMMIT'));
            } catch (Throwable $error) {
                try {
                    $wpdb->query('ROLLBACK');
                } catch (Throwable) {
                }
                throw $error;
            }
            return true;
        } catch (Throwable $error) {
            Frontend::logError('template delete', $error);
            return false;
        }
    }

    public static function registerRoutes(): void
    {
        try {
            $permission = static fn (mixed $request = null): bool => RestGuard::adminAllowed($request);
            register_rest_route('pkmt/v1', '/templates/(?P<id>\d+)', [
                [
                    'methods' => 'GET',
                    'callback' => [self::class, 'restGet'],
                    'permission_callback' => $permission,
                ],
                [
                    'methods' => 'POST',
                    'callback' => [self::class, 'restSave'],
                    'permission_callback' => $permission,
                ],
            ]);
            foreach (['publish', 'unpublish', 'rollback'] as $action) {
                register_rest_route('pkmt/v1', '/templates/(?P<id>\d+)/' . $action, [
                    'methods' => 'POST',
                    'callback' => static fn (mixed $request): mixed => self::restAction($request, $action),
                    'permission_callback' => $permission,
                ]);
            }
        } catch (Throwable $error) {
            Frontend::logError('builder route registration', $error);
        }
    }

    public static function restGet(mixed $request): mixed
    {
        if (!RestGuard::adminAllowed($request)) {
            return RestGuard::forbidden();
        }
        try {
            $template = self::get((int)$request->get_param('id'));
            if ($template === null) {
                return new \WP_Error('pkmt_not_found', __('Template not found.', 'padangkita-microsite-tags'), ['status' => 404]);
            }
            return new \WP_REST_Response($template);
        } catch (Throwable $error) {
            Frontend::logError('builder load', $error);
            return new \WP_Error('pkmt_load_failed', __('Template could not be loaded.', 'padangkita-microsite-tags'), ['status' => 500]);
        }
    }

    public static function restSave(mixed $request): mixed
    {
        if (!RestGuard::adminAllowed($request)) {
            return RestGuard::forbidden();
        }
        try {
            $id = (int)$request->get_param('id');
            $current = self::get($id);
            $ok = self::update($id, [
                'name' => $request->get_param('name'),
                'tag_id' => $request->get_param('tag_id'),
                'target_type' => $request->get_param('target_type') ?: ($current['target_type'] ?? 'tag'),
                'target_id' => $request->get_param('target_id') ?: ($current['target_id'] ?? 0),
                'blocks' => (string)$request->get_param('blocks'),
                'settings' => $request->get_param('settings'),
            ]);
            if (!$ok) {
                return new \WP_Error('pkmt_save_failed', __('Template could not be saved.', 'padangkita-microsite-tags'), ['status' => 500]);
            }
            return new \WP_REST_Response(self::get($id));
        } catch (Throwable $error) {
            Frontend::logError('builder save', $error);
            return new \WP_Error('pkmt_save_failed', __('Template could not be saved.', 'padangkita-microsite-tags'), ['status' => 500]);
        }
    }

    public static function restAction(mixed $request, string $action): mixed
    {
        if (!RestGuard::adminAllowed($request)) {
            return RestGuard::forbidden();
        }
        try {
            $id = (int)$request->get_param('id');
            $ok = match ($action) {
                'publish' => self::publish($id),
                'unpublish' => self::unpublish($id),
                'rollback' => self::rollback($id),
                default => false,
            };
            if (!$ok) {
                return new \WP_Error('pkmt_action_failed', __('Template action failed.', 'padangkita-microsite-tags'), ['status' => 500]);
            }
            return new \WP_REST_Response(self::get($id));
        } catch (Throwable $error) {
            Frontend::logError('builder action', $error);
            return new \WP_Error('pkmt_action_failed', __('Template action failed.', 'padangkita-microsite-tags'), ['status' => 500]);
        }
    }
}
