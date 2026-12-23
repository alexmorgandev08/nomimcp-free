<?php

namespace NomiMCP\Seo\Redirects;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * All in One SEO Pro's Redirection Manager, through its Redirect model, which also keeps the
 * address hashes AIOSEO matches requests with.
 */
final class Aioseo extends Backend
{
    private const MODEL = '\AIOSEO\Plugin\Pro\Redirects\Models\Redirect';

    public static function label(): string
    {
        return 'All in One SEO Pro';
    }

    public static function available(): bool
    {
        return class_exists(self::MODEL);
    }

    public static function all(string $search, int $page, int $perPage): array
    {
        global $wpdb;

        $table  = $wpdb->prefix . 'aioseo_redirects';
        $like   = '%' . $wpdb->esc_like($search) . '%';
        $where  = $search !== '' ? ' WHERE source_url LIKE %s OR target_url LIKE %s' : '';
        $args   = $search !== '' ? [$table, $like, $like] : [$table];
        $total  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i{$where}", $args)); // phpcs:ignore WordPress.DB
        $rows   = $wpdb->get_results($wpdb->prepare("SELECT id, source_url, target_url, type, regex, enabled FROM %i{$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge($args, [$perPage, ($page - 1) * $perPage])), ARRAY_A); // phpcs:ignore WordPress.DB

        return ['rows' => array_map([self::class, 'row'], (array) $rows), 'total' => $total];
    }

    public static function get(string $id): ?array
    {
        $model = self::model($id);

        return $model ? self::row(['id' => $model->id, 'source_url' => $model->source_url, 'target_url' => $model->target_url, 'type' => $model->type, 'regex' => $model->regex, 'enabled' => $model->enabled]) : null;
    }

    public static function create(array $redirect)
    {
        $class = self::MODEL;
        $model = new $class();

        self::fill($model, $redirect);

        try {
            $model->save();
        } catch (\Throwable $e) {
            return new WP_Error('nomimcp_redirect', $e->getMessage());
        }

        return !empty($model->id) ? (string) $model->id : new WP_Error('nomimcp_redirect', __('All in One SEO did not save the redirect.', 'nomimcp'));
    }

    public static function update(string $id, array $redirect)
    {
        $model = self::model($id);

        if (!$model) {
            return new WP_Error('nomimcp_not_found', __('Redirect not found.', 'nomimcp'));
        }

        self::fill($model, $redirect);

        try {
            $model->save();
        } catch (\Throwable $e) {
            return new WP_Error('nomimcp_redirect', $e->getMessage());
        }

        return true;
    }

    public static function disable(string $id)
    {
        $current = self::get($id);

        return $current ? self::update($id, ['enabled' => false] + $current) : new WP_Error('nomimcp_not_found', __('Redirect not found.', 'nomimcp'));
    }

    public static function remove(string $id)
    {
        $model = self::model($id);

        if ($model) {
            $model->delete();
        }

        return true;
    }

    private static function fill($model, array $redirect): void
    {
        $model->source_url = '/' . ltrim($redirect['from'], '/');
        $model->target_url = $redirect['to'];
        $model->type       = (int) $redirect['code'];
        $model->regex      = $redirect['match'] === 'regex';
        $model->enabled    = (bool) $redirect['enabled'];

        if (empty($model->group)) {
            $model->group = 'manual';
        }
    }

    private static function model(string $id)
    {
        try {
            $class = self::MODEL;
            $model = $class::getRedirectById((int) $id);
        } catch (\Throwable $e) {
            return null;
        }

        return $model && !empty($model->id) ? $model : null;
    }

    private static function row(array $row): array
    {
        return ['id' => (string) $row['id'], 'from' => ltrim((string) $row['source_url'], '/'), 'match' => !empty($row['regex']) ? 'regex' : 'exact', 'to' => (string) $row['target_url'], 'code' => (int) $row['type'], 'enabled' => !empty($row['enabled']), 'hits' => null];
    }
}
