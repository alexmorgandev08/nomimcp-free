<?php

namespace NomiMCP\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\RequestScope;
use NomiMCP\Mcp\Server;

/**
 * Signs a request in from an OAuth access token. Tokens are only accepted on the MCP endpoint.
 */
final class BearerAuth
{
    private static ?object $token = null;

    private static bool $invalid = false;

    public static function boot(): void
    {
        add_filter('determine_current_user', [self::class, 'authenticate'], 20);
        add_filter('rest_post_dispatch', [self::class, 'challenge'], 10, 3);
    }

    public static function signedIn(): bool
    {
        return self::$token !== null;
    }

    /**
     * Drop the token of this request, when it turns out not to be for the MCP endpoint.
     */
    public static function forget(): void
    {
        self::$token   = null;
        self::$invalid = true;
    }

    public static function preset(): ?string
    {
        return self::$token->preset ?? null;
    }

    public static function clientName(): ?string
    {
        return self::$token ? (Store::client(self::$token->client_id)->name ?? self::$token->client_id) : null;
    }

    public static function authenticate($userId)
    {
        if ($userId || !RequestScope::isMcpRequest()) {
            return $userId;
        }

        $bearer = self::bearerToken();

        if ($bearer === null) {
            return $userId;
        }

        $token = Store::findToken('access', $bearer);

        if (!$token) {
            self::$invalid = true;

            return $userId;
        }

        self::$token = $token;
        Store::touchGrant((string) $token->grant_id);

        return (int) $token->user_id;
    }

    /**
     * Tell clients without a valid token where the OAuth metadata lives (RFC 9728).
     */
    public static function challenge($response, $server, $request)
    {
        if (!$response instanceof \WP_REST_Response || strpos($request->get_route(), '/' . Server::ROUTE_NAMESPACE . '/' . Server::ROUTE) !== 0) {
            return $response;
        }

        if (!is_user_logged_in() && \in_array($response->get_status(), [401, 403], true)) {
            $header = 'Bearer resource_metadata="' . Endpoints::resourceMetadataUrl() . '"';

            if (self::$invalid) {
                $header .= ', error="invalid_token"';
            }

            $response->set_status(401);
            $response->header('WWW-Authenticate', $header);
        }

        return $response;
    }

    /**
     * Read the header from every place a host may leave it. Many hosts drop HTTP_AUTHORIZATION for PHP.
     */
    public static function authorizationHeader(): string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'REDIRECT_REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (!empty($_SERVER[$key])) {
                return sanitize_text_field(wp_unslash($_SERVER[$key]));
            }
        }

        if (\function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                if (strtolower($name) === 'authorization') {
                    return sanitize_text_field($value);
                }
            }
        }

        return '';
    }

    private static function bearerToken(): ?string
    {
        $header = self::authorizationHeader();

        return stripos($header, 'Bearer ') === 0 ? trim(substr($header, 7)) : null;
    }
}
