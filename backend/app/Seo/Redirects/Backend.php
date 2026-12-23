<?php

namespace NomiMCP\Seo\Redirects;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Where one SEO plugin keeps its redirects.
 *
 * A redirect is passed around as ['id', 'from', 'match', 'to', 'code', 'enabled', 'hits'].
 * "from" is a path without the leading slash, "match" is exact or regex (Rank Math also has
 * contains, start and end), and "to" is empty for 410 and 451.
 */
abstract class Backend
{
    /** Codes every supported plugin can send. */
    public const CODES = [301, 302, 307, 410, 451];

    abstract public static function label(): string;

    abstract public static function available(): bool;

    /**
     * @return string[] Match types this plugin has.
     */
    public static function matches(): array
    {
        return ['exact', 'regex'];
    }

    /**
     * @return array{rows:array[],total:int}
     */
    abstract public static function all(string $search, int $page, int $perPage): array;

    abstract public static function get(string $id): ?array;

    /**
     * @return string|WP_Error ID of the new redirect.
     */
    abstract public static function create(array $redirect);

    /**
     * @return true|WP_Error
     */
    abstract public static function update(string $id, array $redirect);

    /**
     * Stop a redirect, by switching it off where the plugin can, otherwise by removing it.
     *
     * @return true|WP_Error
     */
    abstract public static function disable(string $id);

    /**
     * Remove a redirect for good. Used only by undo, for one that was created by Nomi MCP.
     *
     * @return true|WP_Error
     */
    abstract public static function remove(string $id);

    /**
     * Whether "disable" keeps the redirect, switched off.
     */
    public static function keepsDisabled(): bool
    {
        return true;
    }
}
