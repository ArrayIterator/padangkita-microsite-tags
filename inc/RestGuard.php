<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class RestGuard
{
    public const TOKEN_HEADER = 'X-PKMT-Token';
    private const TOKEN_TTL = 3600;

    public static function referer(mixed $request = null): string
    {
        try {
            if ($request instanceof WP_REST_Request) {
                return (string)$request->get_header('referer');
            }
            return isset($_SERVER['HTTP_REFERER'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        } catch (Throwable) {
            return '';
        }
    }

    public static function refererAllowed(string $referer, ?string $home = null): bool
    {
        try {
            if ($referer === '') {
                return false;
            }
            $home ??= function_exists('home_url') ? home_url('/') : '';
            $homeParts = parse_url($home);
            $parts = parse_url($referer);
            if (!is_array($homeParts) || !is_array($parts)) {
                return false;
            }
            $scheme = strtolower((string)($parts['scheme'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return false;
            }
            $homeHost = strtolower((string)($homeParts['host'] ?? ''));
            $host = strtolower((string)($parts['host'] ?? ''));
            if ($homeHost === '' || $host === '' || !hash_equals($homeHost, $host)) {
                return false;
            }
            if (isset($homeParts['port'])) {
                $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
                if ($port !== (int)$homeParts['port']) {
                    return false;
                }
            }
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function refererPath(string $referer): string
    {
        $path = (string)(parse_url($referer, PHP_URL_PATH) ?? '');
        $homePath = function_exists('home_url')
            ? (string)(parse_url(home_url('/'), PHP_URL_PATH) ?? '/') : '/';
        if ($homePath !== '/' && str_starts_with($path, rtrim($homePath, '/') . '/')) {
            $path = substr($path, strlen(rtrim($homePath, '/')));
        }
        return '/' . ltrim($path, '/');
    }

    public static function adminAllowed(mixed $request = null): bool
    {
        try {
            $referer = self::referer($request);
            if (!self::refererAllowed($referer)) {
                return false;
            }
            if (!str_contains(self::refererPath($referer), '/wp-admin/')) {
                return false;
            }
            $nonce = '';
            if ($request instanceof WP_REST_Request) {
                $nonce = (string)$request->get_header('X-WP-Nonce');
            } elseif (isset($_SERVER['HTTP_X_WP_NONCE'])) {
                $nonce = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WP_NONCE']));
            }
            return current_user_can('manage_options')
                && $nonce !== ''
                && (bool)wp_verify_nonce($nonce, 'wp_rest')
                && self::rateLimit('admin', 180);
        } catch (Throwable $error) {
            Frontend::logError('admin REST guard', $error);
            return false;
        }
    }

    public static function issueToken(string $scope, string $binding): string
    {
        try {
            $payload = [
                's' => $scope,
                'b' => $binding,
                'exp' => time() + self::TOKEN_TTL,
            ];
            $encoded = self::base64Url((string)wp_json_encode($payload));
            return $encoded . '.' . hash_hmac('sha256', $encoded, self::secret());
        } catch (Throwable $error) {
            Frontend::logError('REST token issue', $error);
            return '';
        }
    }

    public static function tokenValid(string $token, string $scope, string $binding): bool
    {
        try {
            $parts = explode('.', $token, 2);
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                return false;
            }
            $expected = hash_hmac('sha256', $parts[0], self::secret());
            if (!hash_equals($expected, $parts[1])) {
                return false;
            }
            $json = base64_decode(strtr($parts[0], '-_', '+/'), true);
            $payload = is_string($json) ? json_decode($json, true) : null;
            return is_array($payload)
                && hash_equals($scope, (string)($payload['s'] ?? ''))
                && hash_equals($binding, (string)($payload['b'] ?? ''))
                && (int)($payload['exp'] ?? 0) >= time();
        } catch (Throwable) {
            return false;
        }
    }

    private static function secret(): string
    {
        if (function_exists('wp_salt')) {
            $salt = (string)wp_salt('auth');
            if ($salt !== '') {
                return $salt;
            }
        }
        $secret = (string)get_option('pkmt_rest_secret', '');
        if ($secret === '') {
            $secret = function_exists('wp_generate_password')
                ? wp_generate_password(64, true, true)
                : hash('sha256', random_bytes(32));
            update_option('pkmt_rest_secret', $secret, false);
        }
        return $secret;
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function botLike(string $userAgent): bool
    {
        $agent = trim($userAgent);
        if ($agent === '' || strlen($agent) < 12) {
            return true;
        }
        return preg_match(
            '/bot|crawl|spider|slurp|curl|wget|python-requests|httpclient|headless|phantom|selenium|scrapy/i',
            $agent
        ) === 1;
    }

    private static function userAgent(mixed $request = null): string
    {
        if ($request instanceof WP_REST_Request) {
            return (string)$request->get_header('user-agent');
        }
        return isset($_SERVER['HTTP_USER_AGENT'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
    }

    public static function rateLimit(string $endpoint, int $limit): bool
    {
        try {
            $ip = isset($_SERVER['REMOTE_ADDR'])
                ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
            $window = (int)floor(time() / 60);
            $key = 'pkmt_rl_' . hash('sha256', $endpoint . '|' . $ip . '|' . $window);
            $count = (int)get_transient($key);
            if ($count >= $limit) {
                return false;
            }
            set_transient($key, $count + 1, 70);
            return true;
        } catch (Throwable $error) {
            Frontend::logError('REST rate limit', $error);
            return false;
        }
    }

    /**
     * The referring page must be a published microsite (or an admin preview
     * of one) whose blocks contain the exact feature being requested.
     */
    public static function micrositePageAllowed(string $referer, callable $contains): bool
    {
        try {
            $path = self::refererPath($referer);
            $targetType = '';
            $targetId = 0;
            if (preg_match('#^/tag/([^/]+)/?$#', $path, $match) === 1) {
                $slug = sanitize_title(urldecode($match[1]));
                $term = get_term_by('slug', $slug, 'post_tag');
                if (!is_object($term) || empty($term->term_id)) {
                    return false;
                }
                $targetType = 'tag';
                $targetId = (int)$term->term_id;
            } elseif (function_exists('url_to_postid')) {
                $postId = (int)url_to_postid($referer);
                $post = $postId > 0 && function_exists('get_post') ? get_post($postId) : null;
                if (!is_object($post) || ($post->post_type ?? '') !== 'page') {
                    return false;
                }
                $targetType = 'page';
                $targetId = $postId;
            } else {
                return false;
            }
            $query = [];
            parse_str((string)(parse_url($referer, PHP_URL_QUERY) ?? ''), $query);
            $previewId = isset($query['pkmt_preview']) ? absint($query['pkmt_preview']) : 0;
            if ($previewId > 0) {
                $nonce = isset($query['_wpnonce'])
                    ? sanitize_text_field((string)$query['_wpnonce']) : '';
                if (
                    !current_user_can('manage_options')
                    || $nonce === ''
                    || !wp_verify_nonce($nonce, 'pkmt_preview_' . $previewId)
                ) {
                    return false;
                }
                $template = Templates::get($previewId);
                return $template !== null
                    && $template['target_type'] === $targetType
                    && $template['target_id'] === $targetId
                    && (bool)$contains((string)$template['blocks']);
            }
            $template = Templates::publishedForTarget($targetType, $targetId);
            if ($template !== null && (bool)$contains((string)$template['blocks'])) {
                return true;
            }
            if ($targetType === 'page' && function_exists('get_post_meta')) {
                $file = (string)get_post_meta($targetId, '_wp_page_template', true);
                if (preg_match('/^pkmt-microsite-(\d+)\.php$/', $file, $match) === 1) {
                    $selected = Templates::get((int)$match[1]);
                    return $selected !== null
                        && $selected['target_type'] === 'page'
                        && $selected['status'] === 'published'
                        && (bool)$contains((string)$selected['blocks']);
                }
            }
            return false;
        } catch (Throwable $error) {
            Frontend::logError('microsite page guard', $error);
            return false;
        }
    }

    public static function publicAllowed(
        mixed $request,
        string $endpoint,
        string $binding,
        callable $contains,
        int $rateLimit = 90
    ): bool {
        try {
            $referer = self::referer($request);
            if (!self::refererAllowed($referer)) {
                return false;
            }
            if (self::botLike(self::userAgent($request))) {
                return false;
            }
            if (!self::rateLimit($endpoint, $rateLimit)) {
                return false;
            }
            $token = $request instanceof WP_REST_Request
                ? (string)$request->get_header(self::TOKEN_HEADER) : '';
            if (!self::tokenValid($token, $endpoint, $binding)) {
                return false;
            }
            return self::micrositePageAllowed($referer, $contains);
        } catch (Throwable $error) {
            Frontend::logError('public REST guard', $error);
            return false;
        }
    }

    public static function forbidden(): WP_Error
    {
        return new WP_Error('pkmt_forbidden', __('Forbidden.', 'padangkita-microsite-tags'), ['status' => 403]);
    }

    public static function forbiddenResponse(array $data = []): WP_REST_Response
    {
        $response = new WP_REST_Response($data, 403);
        return $response;
    }
}
