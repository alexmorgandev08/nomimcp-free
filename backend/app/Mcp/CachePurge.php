<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clear page caches when AI access changes.
 *
 * Caching plugins and hosts keep copies of the sign-in discovery documents under /.well-known/.
 * After AI access is switched on or off, a stale copy sends AI apps to the wrong place or tells
 * them the site has no MCP server, so every page cache the site uses is cleared.
 */
final class CachePurge
{
    /**
     * @return string[] Names of the caches that were cleared.
     */
    public static function purge(): array
    {
        $cleared = [];

        foreach (self::caches() as $name => $clear) {
            try {
                if ($clear()) {
                    $cleared[] = $name;
                }
            } catch (\Throwable $e) {
                // One cache failing must not stop the others.
            }
        }

        wp_cache_flush();

        /**
         * After Nomi MCP cleared page caches, for caches it does not know.
         *
         * @param string[] $cleared
         */
        do_action('nomimcp_cache_purged', $cleared);

        return $cleared;
    }

    /**
     * Names of page caches that seem to be in use.
     *
     * @return string[]
     */
    public static function present(): array
    {
        $present = [];

        foreach (self::caches(true) as $name => $test) {
            if ($test()) {
                $present[] = $name;
            }
        }

        return $present;
    }

    /**
     * @return array<string,callable> Cache name => clearing function, or with $test a presence check.
     */
    private static function caches(bool $test = false): array
    {
        $caches = [
            'WP Rocket'        => [static fn () => \function_exists('rocket_clean_domain'), static fn () => rocket_clean_domain()],
            'W3 Total Cache'   => [static fn () => \function_exists('w3tc_flush_all'), static fn () => w3tc_flush_all()],
            'LiteSpeed Cache'  => [static fn () => \defined('LSCWP_V'), static fn () => do_action('litespeed_purge_all')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'WP Super Cache'   => [static fn () => \function_exists('wp_cache_clear_cache'), static fn () => wp_cache_clear_cache()],
            'WP Fastest Cache' => [static fn () => isset($GLOBALS['wp_fastest_cache']) && method_exists($GLOBALS['wp_fastest_cache'], 'deleteCache'), static fn () => $GLOBALS['wp_fastest_cache']->deleteCache(true)],
            'SiteGround'       => [static fn () => \function_exists('sg_cachepress_purge_cache'), static fn () => sg_cachepress_purge_cache()],
            'Cache Enabler'    => [static fn () => \class_exists('\Cache_Enabler'), static fn () => do_action('cache_enabler_clear_complete_cache')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'Breeze'           => [static fn () => \class_exists('\Breeze_PurgeCache'), static fn () => do_action('breeze_clear_all_cache')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'Hummingbird'      => [static fn () => \class_exists('\Hummingbird\WP_Hummingbird'), static fn () => do_action('wphb_clear_page_cache')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'Nginx Helper'     => [static fn () => \defined('NGINX_HELPER_BASENAME'), static fn () => do_action('rt_nginx_helper_purge_all')], // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'Comet Cache'      => [static fn () => \class_exists('\comet_cache'), static fn () => \comet_cache::clear()],
            'WP Engine'        => [static fn () => \class_exists('\WpeCommon'), static function () {
                \WpeCommon::purge_memcached();

                return \WpeCommon::purge_varnish_cache();
            }],
            'Kinsta'           => [static fn () => isset($GLOBALS['kinsta_cache']) && \is_object($GLOBALS['kinsta_cache']), static fn () => $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_caches()],
            'Pantheon'         => [static fn () => \function_exists('pantheon_wp_clear_edge_all'), static fn () => pantheon_wp_clear_edge_all()],
            'Cloudflare'       => [static fn () => \class_exists('\CF\WordPress\Hooks'), static fn () => (new \CF\WordPress\Hooks())->purgeCacheEverything()],
        ];

        $out = [];

        foreach ($caches as $name => [$present, $clear]) {
            $out[$name] = $test ? $present : static function () use ($present, $clear): bool {
                if (!$present()) {
                    return false;
                }

                $clear();

                return true;
            };
        }

        return $out;
    }
}
