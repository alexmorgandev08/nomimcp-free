<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Upkeep that changes no content, settings or files.
 */
final class MaintenanceTools
{
    public static function tools(): array
    {
        return [
            [
                'name'        => 'clear_cache',
                'label'       => 'Clear cache',
                'description' => 'Clear the object cache and the page cache of common caching plugins.',
                'group'       => 'Maintenance',
                'risk'        => 'admin',
                'cap'         => 'manage_options',
                'input'       => [],
                'handler'     => [self::class, 'clearCache'],
            ],
        ];
    }

    public static function clearCache(): array
    {
        $cleared = ['object cache'];
        wp_cache_flush();

        // Each entry: label => function that clears that plugin's page cache, if the plugin is active.
        $pageCaches = [
            'WP Rocket'       => 'rocket_clean_domain',
            'W3 Total Cache'  => 'w3tc_flush_all',
            'WP Super Cache'  => 'wp_cache_clear_cache',
            'WP Fastest Cache' => static function () {
                if (isset($GLOBALS['wp_fastest_cache']) && method_exists($GLOBALS['wp_fastest_cache'], 'deleteCache')) {
                    $GLOBALS['wp_fastest_cache']->deleteCache(true);

                    return true;
                }

                return false;
            },
            'LiteSpeed Cache' => static function () {
                if (\defined('LSCWP_V')) {
                    do_action('litespeed_purge_all');

                    return true;
                }

                return false;
            },
            'SiteGround Optimizer' => 'sg_cachepress_purge_cache',
            'Autoptimize'          => static function () {
                if (class_exists('autoptimizeCache')) {
                    \autoptimizeCache::clearall();

                    return true;
                }

                return false;
            },
        ];

        foreach ($pageCaches as $label => $clear) {
            if (\is_string($clear) ? \function_exists($clear) && ($clear() || true) : $clear()) {
                $cleared[] = $label;
            }
        }

        return ['cleared' => $cleared, '_summary' => 'Cleared ' . implode(', ', $cleared)];
    }
}
