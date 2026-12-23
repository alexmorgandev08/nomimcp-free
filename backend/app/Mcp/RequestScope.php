<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\OAuth\BearerAuth;
use WP;
use WP_Error;
use WP_User;

/**
 * Keeps the sign-ins of AI apps on the MCP endpoint.
 *
 * An OAuth token, and an Application Password made on the Nomi MCP page, sign the app in for one address only:
 * the MCP server. On every other address (the WordPress REST API, the dashboard's own API, XML-RPC, pages)
 * they do not sign anyone in, so an AI app can only use the tools and never the rest of the site.
 */
final class RequestScope
{
    public static function boot(): void
    {
        add_action('wp_authenticate_application_password_errors', [self::class, 'limitAppPassword'], 10, 3);
        // Before WordPress hands the request to the REST API (priority 10).
        add_action('parse_request', [self::class, 'enforce'], 0);
    }

    public static function route(): string
    {
        return '/' . Server::ROUTE_NAMESPACE . '/' . Server::ROUTE;
    }

    /**
     * Whether the requested address is the MCP endpoint, and nothing else. It runs before WordPress has read
     * the request, so it reads the address the same way WordPress will, and refuses whatever it is not sure of.
     */
    public static function isMcpRequest(): bool
    {
        $uri  = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = (string) wp_parse_url($uri, PHP_URL_PATH);
        $home = untrailingslashit((string) wp_parse_url(home_url(), PHP_URL_PATH));

        if ($home !== '' && $path !== $home && strpos($path, $home . '/') !== 0) {
            return false;
        }

        $path = (string) preg_replace('#^/index\.php(?=/|$)#', '', substr($path, \strlen($home)));

        // phpcs:disable WordPress.Security.NonceVerification -- Only compared with the fixed address of the MCP endpoint.
        // A "rest_route" value, posted or in the query, decides where WordPress sends the request, whatever the path says.
        if (isset($_POST['rest_route']) || isset($_GET['rest_route'])) {
            $route = wp_unslash($_POST['rest_route'] ?? $_GET['rest_route']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared, never used.

            return \in_array($path, ['', '/'], true) && \is_string($route) && untrailingslashit($route) === self::route();
        }
        // phpcs:enable

        return untrailingslashit($path) === '/' . rest_get_url_prefix() . self::route();
    }

    /**
     * An Application Password made on the Nomi MCP page is refused everywhere but on the MCP endpoint.
     * Passwords the user made on their profile page are WordPress's own and are not touched.
     *
     * @param WP_Error $error
     * @param WP_User  $user
     * @param array    $item  The Application Password.
     */
    public static function limitAppPassword($error, $user, $item): void
    {
        $ours = $user instanceof WP_User && AppPasswords::preset($user->ID, (string) ($item['uuid'] ?? '')) !== null;

        if ($ours && $error instanceof WP_Error && !self::isMcpRequest()) {
            $error->add('nomimcp_scope', __('This password only works for the Nomi MCP server address.', 'nomimcp'));
        }
    }

    /**
     * The last word: WordPress has now decided where the request goes. If an AI app's sign-in was accepted
     * and the request goes anywhere but the MCP endpoint, the sign-in is taken back.
     */
    public static function enforce(WP $wp): void
    {
        if (!Connection::isAiApp() || untrailingslashit((string) ($wp->query_vars['rest_route'] ?? '')) === self::route()) {
            return;
        }

        BearerAuth::forget();
        wp_set_current_user(0);
    }
}
