<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Recognise hosts, edge networks and security plugins that are known to stop AI apps from
 * signing in or calling the MCP server, and say what to change.
 *
 * Detection uses what the server itself shows (constants, server variables, request headers,
 * active plugins). Nothing is looked up elsewhere.
 */
final class Hosting
{
    /**
     * @return array<int,array{id:string,name:string,kind:string,advice:string}>
     */
    public static function detect(): array
    {
        $found = [];

        foreach (self::known() as $id => $entry) {
            if (($entry['test'])()) {
                $found[] = ['id' => $id, 'name' => $entry['name'], 'kind' => $entry['kind'], 'advice' => $entry['advice']];
            }
        }

        /**
         * Add or correct what was detected about the hosting.
         *
         * @param array $found id, name, kind (host, edge, security, cache), advice
         */
        return (array) apply_filters('nomimcp_hosting_detected', $found);
    }

    /**
     * The paths an AI app must reach, for advice texts.
     */
    public static function paths(): string
    {
        return '/wp-json/nomimcp/*, /.well-known/oauth-*, ?nomimcp_oauth=';
    }

    private static function known(): array
    {
        $server = static fn (string $key): bool => !empty($_SERVER[$key]);
        $plugin = static fn (string $file): bool => \in_array($file, (array) get_option('active_plugins', []), true) || (is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[$file]));
        $paths  = self::paths();

        return [
            'cloudflare' => [
                'name'   => 'Cloudflare',
                'kind'   => 'edge',
                'test'   => static fn () => $server('HTTP_CF_RAY') || $server('HTTP_CF_CONNECTING_IP'),
                'advice' => sprintf(/* translators: %s: paths */ __('Cloudflare\'s Bot Fight Mode and WAF rules often block AI apps. In Security → WAF, add a rule that skips them for %s, and do not cache /.well-known/.', 'nomimcp'), $paths),
            ],
            'sucuri' => [
                'name'   => 'Sucuri firewall',
                'kind'   => 'edge',
                'test'   => static fn () => $server('HTTP_X_SUCURI_ID') || $server('HTTP_X_SUCURI_CLIENTIP'),
                'advice' => sprintf(/* translators: %s: paths */ __('Allow %s in Sucuri\'s firewall (Access Control → Allowlist URL paths).', 'nomimcp'), $paths),
            ],
            'wpengine' => [
                'name'   => 'WP Engine',
                'kind'   => 'host',
                'test'   => static fn () => \function_exists('is_wpe') || \defined('WPE_APIKEY'),
                'advice' => __('WP Engine caches /.well-known/ and may strip the Authorization header. Ask support to exclude /.well-known/oauth-* and /wp-json/nomimcp/ from the cache and to pass the Authorization header.', 'nomimcp'),
            ],
            'kinsta' => [
                'name'   => 'Kinsta',
                'kind'   => 'host',
                'test'   => static fn () => \defined('KINSTA_CACHE_ZONE') || $server('HTTP_X_KINSTA_EDGE_CACHE'),
                'advice' => __('Exclude /.well-known/oauth-* and /wp-json/nomimcp/ from Kinsta\'s edge cache in MyKinsta → Tools → Cache, or ask support to.', 'nomimcp'),
            ],
            'siteground' => [
                'name'   => 'SiteGround',
                'kind'   => 'host',
                'test'   => static fn () => \defined('SG_OPTIMIZER_VERSION') || \class_exists('\SiteGround_Optimizer\Loader\Loader') || (isset($_SERVER['SERVER_SOFTWARE']) && stripos(sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])), 'siteground') !== false),
                'advice' => __('SiteGround\'s AI crawler protection can block AI apps. In Site Tools → Security, allow them, and exclude /.well-known/ and /wp-json/nomimcp/ from Dynamic Caching.', 'nomimcp'),
            ],
            'godaddy' => [
                'name'   => 'GoDaddy Managed WordPress',
                'kind'   => 'host',
                'test'   => static fn () => \defined('GD_SYSTEM_PLUGIN_DIR') || \class_exists('\WPaaS\Plugin'),
                'advice' => __('GoDaddy\'s firewall may block AI apps. Ask support to allow requests to /wp-json/nomimcp/ and /.well-known/oauth-*.', 'nomimcp'),
            ],
            'pantheon' => [
                'name'   => 'Pantheon',
                'kind'   => 'host',
                'test'   => static fn () => isset($_ENV['PANTHEON_ENVIRONMENT']) || \defined('PANTHEON_ENVIRONMENT'),
                'advice' => __('Pantheon\'s edge cache keeps /.well-known/ answers. Clear the cache after changing AI access, or exclude these paths in pantheon.yml.', 'nomimcp'),
            ],
            'wpcom' => [
                'name'   => 'WordPress.com',
                'kind'   => 'host',
                'test'   => static fn () => \defined('IS_WPCOM') || \defined('ATOMIC_SITE_ID') || \defined('WPCOMSH_VERSION'),
                'advice' => __('WordPress.com needs a Business plan or higher to run plugins, and its edge cache keeps /.well-known/. Clear the cache in Settings → Performance after changing AI access.', 'nomimcp'),
            ],
            'flywheel' => [
                'name'   => 'Flywheel',
                'kind'   => 'host',
                'test'   => static fn () => \defined('FLYWHEEL_CONFIG_DIR') || \defined('FLYWHEEL_PLUGIN_DIR'),
                'advice' => __('Ask Flywheel support to exclude /.well-known/oauth-* and /wp-json/nomimcp/ from caching.', 'nomimcp'),
            ],
            'wordfence' => [
                'name'   => 'Wordfence',
                'kind'   => 'security',
                'test'   => static fn () => $plugin('wordfence/wordfence.php'),
                'advice' => sprintf(/* translators: %s: paths */ __('Wordfence can block AI apps as bots. In Wordfence → Firewall → Allowlisted URLs, add %s.', 'nomimcp'), $paths),
            ],
            'solid_security' => [
                'name'   => 'Solid Security',
                'kind'   => 'security',
                'test'   => static fn () => $plugin('better-wp-security/better-wp-security.php') || $plugin('ithemes-security-pro/ithemes-security-pro.php'),
                'advice' => __('Solid Security can turn off the REST API for visitors and block unknown user agents. Keep the REST API on and allow /wp-json/nomimcp/.', 'nomimcp'),
            ],
            'aios' => [
                'name'   => 'All In One WP Security',
                'kind'   => 'security',
                'test'   => static fn () => $plugin('all-in-one-wp-security-and-firewall/wp-security.php'),
                'advice' => __('Its 6G firewall and REST API lock can block AI apps. Allow /wp-json/nomimcp/ and /.well-known/.', 'nomimcp'),
            ],
            'disable_rest' => [
                'name'   => 'Disable REST API',
                'kind'   => 'security',
                'test'   => static fn () => $plugin('disable-json-api/disable-json-api.php') || $plugin('disable-wp-rest-api/disable-wp-rest-api.php'),
                'advice' => __('This plugin turns off the REST API that AI apps use. Allow the nomimcp routes in its settings, or switch it off.', 'nomimcp'),
            ],
        ];
    }
}
