<?php

namespace NomiMCP\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * One-click fixes for connection problems the diagnostics find.
 *
 * Server rules go in one marked block at the top of .htaccess, so they run before the WordPress block
 * and can be removed again cleanly.
 */
final class Fixer
{
    public const MARKER = 'Nomi MCP';

    /** Diagnostic IDs whose fix changes .htaccess. */
    private const HTACCESS_CHECKS = ['auth_header', 'wellknown_oauth-protected-resource', 'wellknown_oauth-authorization-server'];

    private const RULES = [
        '<IfModule mod_setenvif.c>',
        'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1',
        '</IfModule>',
        '<IfModule mod_rewrite.c>',
        'RewriteEngine On',
        'RewriteCond %{HTTP:Authorization} .',
        'RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]',
        'RewriteCond %{REQUEST_FILENAME} !-f',
        'RewriteRule ^\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/.*)?$ index.php [L]',
        '</IfModule>',
    ];

    /**
     * Which diagnostic IDs this server can fix automatically.
     */
    public static function fixable(string $checkId): bool
    {
        if ($checkId === 'permalinks' || $checkId === 'page_cache') {
            return true;
        }

        return self::changesHtaccess($checkId) && self::canWriteHtaccess();
    }

    public static function changesHtaccess(string $checkId): bool
    {
        return \in_array($checkId, self::HTACCESS_CHECKS, true);
    }

    /**
     * @return true|WP_Error
     */
    public static function apply(string $checkId)
    {
        if (!self::fixable($checkId)) {
            return new WP_Error('nomimcp_not_fixable', __('This problem cannot be fixed automatically on this server.', 'nomimcp'));
        }

        if ($checkId === 'page_cache') {
            \NomiMCP\Mcp\CachePurge::purge();

            return true;
        }

        if ($checkId === 'permalinks') {
            global $wp_rewrite;
            $wp_rewrite->set_permalink_structure('/%postname%/');
            flush_rewrite_rules(true);

            return true;
        }

        return self::writeRules();
    }

    /**
     * Take the Nomi MCP block out of .htaccess again.
     *
     * @return true|WP_Error
     */
    public static function removeRules()
    {
        $path = self::htaccessPath();

        if (!is_file($path)) {
            return true;
        }

        return self::save($path, self::withoutBlock((string) file_get_contents($path))); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    public static function hasRules(): bool
    {
        $path = self::htaccessPath();

        return is_file($path) && strpos((string) file_get_contents($path), '# BEGIN ' . self::MARKER) !== false; // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    public static function htaccessPath(): string
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';

        return (string) apply_filters('nomimcp_htaccess_path', get_home_path() . '.htaccess');
    }

    /**
     * Who may change the server rules. On a multisite network all sites share one .htaccess, so it takes a network administrator.
     */
    public static function userMayWriteHtaccess(): bool
    {
        return current_user_can(is_multisite() ? 'manage_network_options' : 'manage_options');
    }

    private static function canWriteHtaccess(): bool
    {
        global $is_apache;

        if (!self::userMayWriteHtaccess()) {
            return false;
        }

        if (!$is_apache && !apply_filters('nomimcp_force_htaccess', false)) {
            return false;
        }

        $path = self::htaccessPath();

        return is_file($path) ? wp_is_writable($path) : wp_is_writable(\dirname($path));
    }

    /**
     * @return true|WP_Error
     */
    private static function writeRules()
    {
        $path     = self::htaccessPath();
        $current  = is_file($path) ? (string) file_get_contents($path) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
        $block    = '# BEGIN ' . self::MARKER . "\n" . implode("\n", self::RULES) . "\n# END " . self::MARKER . "\n\n";
        $contents = $block . ltrim(self::withoutBlock($current));

        return self::save($path, $contents);
    }

    private static function withoutBlock(string $contents): string
    {
        $pattern = '/# BEGIN ' . preg_quote(self::MARKER, '/') . '.*?# END ' . preg_quote(self::MARKER, '/') . "\n*/s";

        return (string) preg_replace($pattern, '', $contents);
    }

    /**
     * @return true|WP_Error
     */
    private static function save(string $path, string $contents)
    {
        return is_wp_error(\NomiMCP\Mcp\Files::put($path, $contents))
            ? new WP_Error('nomimcp_htaccess', __('Could not write to .htaccess.', 'nomimcp'))
            : true;
    }
}
