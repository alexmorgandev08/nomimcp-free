<?php

namespace NomiMCP\Seo\Redirects;

if (!defined('ABSPATH')) {
    exit;
}

use RankMath\Redirections\DB;
use WP_Error;

/**
 * Rank Math's Redirections module.
 */
final class RankMath extends Backend
{
    public static function label(): string
    {
        return 'Rank Math';
    }

    public static function available(): bool
    {
        return class_exists('\RankMath\Redirections\DB') && class_exists('\RankMath\Helper') && \RankMath\Helper::is_module_active('redirections');
    }

    public static function matches(): array
    {
        return ['exact', 'contains', 'start', 'end', 'regex'];
    }

    public static function all(string $search, int $page, int $perPage): array
    {
        $result = DB::get_redirections(['limit' => $perPage, 'paged' => $page, 'search' => $search, 'status' => 'all']);

        return ['rows' => array_map([self::class, 'row'], (array) ($result['redirections'] ?? [])), 'total' => (int) ($result['count'] ?? 0)];
    }

    public static function get(string $id): ?array
    {
        $row = DB::get_redirection_by_id((int) $id);

        return $row ? self::row($row) : null;
    }

    public static function create(array $redirect)
    {
        $id = DB::add(self::fields($redirect));

        return $id ? (string) $id : new WP_Error('nomimcp_redirect', __('Rank Math could not save the redirect.', 'nomimcp'));
    }

    public static function update(string $id, array $redirect)
    {
        if (!method_exists(DB::class, 'update')) {
            return new WP_Error('nomimcp_redirect', __('This version of Rank Math cannot change a redirect. Switch it off and create a new one.', 'nomimcp'));
        }

        DB::update(['id' => (int) $id] + self::fields($redirect));

        return true;
    }

    public static function disable(string $id)
    {
        DB::change_status([(int) $id], 'inactive');

        return true;
    }

    public static function remove(string $id)
    {
        if (method_exists(DB::class, 'delete')) {
            DB::delete([(int) $id]);
        } else {
            DB::change_status([(int) $id], 'trashed');
        }

        return true;
    }

    private static function fields(array $redirect): array
    {
        return [
            'sources'     => [['pattern' => $redirect['from'], 'comparison' => $redirect['match']]],
            'url_to'      => $redirect['to'],
            'header_code' => (int) $redirect['code'],
            'status'      => $redirect['enabled'] ? 'active' : 'inactive',
        ];
    }

    private static function row($row): array
    {
        $row     = (array) $row;
        $sources = (array) maybe_unserialize($row['sources'] ?? []);
        $first   = (array) ($sources[0] ?? []);

        return ['id' => (string) ($row['id'] ?? ''), 'from' => (string) ($first['pattern'] ?? ''), 'match' => (string) ($first['comparison'] ?? 'exact'), 'more_sources' => max(0, \count($sources) - 1), 'to' => (string) ($row['url_to'] ?? ''), 'code' => (int) ($row['header_code'] ?? 301), 'enabled' => ($row['status'] ?? '') === 'active', 'hits' => (int) ($row['hits'] ?? 0)];
    }
}
