<?php

namespace NomiMCP\Seo\Redirects;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * SEOPress Pro's redirections: posts of the "seopress_404" type, whose title is the old address.
 *
 * The same post type also holds the 404 log, so only posts with a redirect type are redirects.
 */
final class SeoPress extends Backend
{
    private const TYPE = 'seopress_404';

    private const META = [
        'enabled' => '_seopress_redirections_enabled',
        'regex'   => '_seopress_redirections_enabled_regex',
        'code'    => '_seopress_redirections_type',
        'to'      => '_seopress_redirections_value',
        'param'   => '_seopress_redirections_param',
        'logged'  => '_seopress_redirections_logged_status',
    ];

    public static function label(): string
    {
        return 'SEOPress Pro';
    }

    public static function available(): bool
    {
        return \defined('SEOPRESS_PRO_VERSION') && post_type_exists(self::TYPE);
    }

    public static function all(string $search, int $page, int $perPage): array
    {
        $query = new \WP_Query(['post_type' => self::TYPE, 'post_status' => 'any', 's' => $search, 'posts_per_page' => $perPage, 'paged' => $page, 'meta_key' => self::META['code'], 'meta_compare' => 'EXISTS', 'orderby' => 'ID', 'order' => 'DESC']); // phpcs:ignore WordPress.DB.SlowDBQuery

        return ['rows' => array_map([self::class, 'row'], $query->posts), 'total' => (int) $query->found_posts];
    }

    public static function get(string $id): ?array
    {
        $post = get_post((int) $id);

        return $post && $post->post_type === self::TYPE && $post->post_status !== 'trash' ? self::row($post) : null;
    }

    public static function create(array $redirect)
    {
        $id = wp_insert_post(['post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => $redirect['from']], true);

        if (is_wp_error($id)) {
            return $id;
        }

        self::write($id, $redirect);

        return (string) $id;
    }

    public static function update(string $id, array $redirect)
    {
        $done = wp_update_post(['ID' => (int) $id, 'post_title' => $redirect['from']], true);

        if (is_wp_error($done)) {
            return $done;
        }

        self::write((int) $id, $redirect);

        return true;
    }

    public static function disable(string $id)
    {
        delete_post_meta((int) $id, self::META['enabled']);

        return true;
    }

    public static function remove(string $id)
    {
        wp_trash_post((int) $id);

        return true;
    }

    private static function write(int $id, array $redirect): void
    {
        // SEOPress stores "yes" for a switch that is on and nothing for one that is off.
        foreach (['enabled' => $redirect['enabled'], 'regex' => $redirect['match'] === 'regex'] as $flag => $on) {
            if ($on) {
                update_post_meta($id, self::META[$flag], 'yes');
            } else {
                delete_post_meta($id, self::META[$flag]);
            }
        }

        update_post_meta($id, self::META['code'], (string) $redirect['code']);
        update_post_meta($id, self::META['to'], $redirect['to']);

        if (!metadata_exists('post', $id, self::META['param'])) {
            update_post_meta($id, self::META['param'], 'exact_match');
        }

        if (!metadata_exists('post', $id, self::META['logged'])) {
            update_post_meta($id, self::META['logged'], 'both');
        }
    }

    private static function row(\WP_Post $post): array
    {
        $meta = static fn (string $key) => get_post_meta($post->ID, self::META[$key], true);

        return ['id' => (string) $post->ID, 'from' => ltrim($post->post_title, '/'), 'match' => $meta('regex') === 'yes' ? 'regex' : 'exact', 'to' => (string) $meta('to'), 'code' => (int) ($meta('code') ?: 301), 'enabled' => $meta('enabled') === 'yes', 'hits' => (int) get_post_meta($post->ID, 'seopress_404_count', true)];
    }
}
