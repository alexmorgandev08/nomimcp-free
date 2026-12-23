<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Application_Passwords;
use WP_Error;

/**
 * Application Passwords created from the Nomi MCP page, each with its own preset.
 *
 * The preset is kept in user meta keyed by the password's UUID. Passwords created elsewhere have no
 * entry and get the site preset.
 */
final class AppPasswords
{
    private const META = '_nomimcp_app_passwords';

    /**
     * @return array{password:string,uuid:string}|WP_Error
     */
    public static function create(int $userId, string $preset, string $appName)
    {
        if (!\in_array($preset, Settings::PRESETS, true)) {
            $preset = 'read_only';
        }

        $name    = trim($appName) !== '' ? sanitize_text_field($appName) : 'AI app';
        $created = WP_Application_Passwords::create_new_application_password($userId, [
            'name' => sprintf('Nomi MCP: %s (%s)', mb_substr($name, 0, 60), gmdate('Y-m-d')),
        ]);

        if (is_wp_error($created)) {
            return $created;
        }

        [$password, $item] = $created;

        $map               = self::map($userId);
        $map[$item['uuid']] = $preset;
        update_user_meta($userId, self::META, $map);

        return ['password' => $password, 'uuid' => $item['uuid']];
    }

    public static function preset(int $userId, string $uuid): ?string
    {
        return self::map($userId)[$uuid] ?? null;
    }

    /**
     * Connections that use a Nomi MCP Application Password, for the admin page.
     */
    public static function connections(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare("SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::META)); // phpcs:ignore WordPress.DB

        $connections = [];

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $map    = maybe_unserialize($row->meta_value);
            $user   = get_userdata($userId);

            foreach (\is_array($map) ? $map : [] as $uuid => $preset) {
                $item = WP_Application_Passwords::get_user_application_password($userId, $uuid);

                if (!$item) {
                    continue;
                }

                $connections[] = [
                    'grant_id'     => 'app-' . $uuid,
                    'type'         => 'app_password',
                    'client'       => $item['name'],
                    'user'         => $user ? $user->display_name : '',
                    'preset'       => $preset,
                    'connected_at' => gmdate('c', (int) $item['created']),
                    'last_used_at' => $item['last_used'] ? gmdate('c', (int) $item['last_used']) : null,
                ];
            }
        }

        return $connections;
    }

    /**
     * Delete the Application Password behind a connection ID like "app-<uuid>". Returns false if it is not one of ours.
     */
    public static function revoke(string $connectionId): bool
    {
        if (strpos($connectionId, 'app-') !== 0) {
            return false;
        }

        $uuid = substr($connectionId, 4);

        foreach (get_users(['meta_key' => self::META, 'fields' => 'ID']) as $userId) { // phpcs:ignore WordPress.DB.SlowDBQuery
            $map = self::map((int) $userId);

            if (!isset($map[$uuid])) {
                continue;
            }

            WP_Application_Passwords::delete_application_password((int) $userId, $uuid);
            unset($map[$uuid]);
            update_user_meta((int) $userId, self::META, $map);

            return true;
        }

        return false;
    }

    /**
     * Revoke every Application Password made from the Nomi MCP page, for all users. Used when the plugin is uninstalled.
     */
    public static function revokeAll(): void
    {
        foreach (get_users(['meta_key' => self::META, 'fields' => 'ID', 'blog_id' => 0]) as $userId) { // phpcs:ignore WordPress.DB.SlowDBQuery
            foreach (array_keys(self::map((int) $userId)) as $uuid) {
                WP_Application_Passwords::delete_application_password((int) $userId, (string) $uuid);
            }
        }

        delete_metadata('user', 0, self::META, '', true);
    }

    private static function map(int $userId): array
    {
        $map = get_user_meta($userId, self::META, true);

        return \is_array($map) ? $map : [];
    }
}
