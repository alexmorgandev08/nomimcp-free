<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\OAuth\BearerAuth;

/**
 * Who is calling: an OAuth app or an Application Password created by Nomi MCP, and the preset chosen for it.
 */
final class Connection
{
    /**
     * Preset chosen for this connection, or null when none was chosen (the site preset applies).
     */
    public static function preset(): ?string
    {
        $oauth = BearerAuth::preset();

        if ($oauth !== null) {
            return $oauth;
        }

        $uuid = self::appPasswordUuid();

        return $uuid ? AppPasswords::preset(get_current_user_id(), $uuid) : null;
    }

    /**
     * Whether this request is signed in as an AI app: with an OAuth token, or an Application Password made on the Nomi MCP page.
     */
    public static function isAiApp(): bool
    {
        if (BearerAuth::signedIn()) {
            return true;
        }

        $uuid = self::appPasswordUuid();

        return $uuid !== null && AppPasswords::preset(get_current_user_id(), $uuid) !== null;
    }

    private static ?string $actingAs = null;

    /**
     * Name the caller for the activity log when a request does not come from a connected app.
     */
    public static function actAs(string $name): void
    {
        self::$actingAs = $name;
    }

    public static function name(): string
    {
        if (self::$actingAs !== null) {
            return self::$actingAs;
        }

        $client = BearerAuth::clientName();

        if ($client !== null) {
            return $client;
        }

        $uuid = self::appPasswordUuid();

        if ($uuid) {
            $item = \WP_Application_Passwords::get_user_application_password(get_current_user_id(), $uuid);

            return $item ? $item['name'] : 'Application Password';
        }

        return \defined('WP_CLI') && WP_CLI ? 'WP-CLI' : 'Direct';
    }

    private static function appPasswordUuid(): ?string
    {
        $uuid = \function_exists('rest_get_authenticated_app_password') ? rest_get_authenticated_app_password() : null;

        return \is_string($uuid) && $uuid !== '' ? $uuid : null;
    }
}
