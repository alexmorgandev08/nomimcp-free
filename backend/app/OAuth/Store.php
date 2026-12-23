<?php

namespace NomiMCP\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Database access for OAuth clients and tokens. Only SHA-256 hashes of tokens are stored.
 */
final class Store
{
    public const CODE_TTL = 10 * MINUTE_IN_SECONDS;

    public const ACCESS_TTL = HOUR_IN_SECONDS;

    public const REFRESH_TTL = 30 * DAY_IN_SECONDS;

    private static array $clients = [];

    public static function clientsTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'nomimcp_oauth_clients';
    }

    public static function tokensTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'nomimcp_oauth_tokens';
    }

    public static function registerClient(string $name, array $redirectUris): string
    {
        global $wpdb;

        $clientId = 'nomi_' . wp_generate_password(32, false);

        $wpdb->insert(self::clientsTable(), [
            'client_id'     => $clientId,
            'name'          => $name,
            'redirect_uris' => wp_json_encode(array_values($redirectUris)),
            'created_at'    => current_time('mysql', true),
        ]);

        return $clientId;
    }

    public static function client(string $clientId): ?object
    {
        global $wpdb;

        if (\array_key_exists($clientId, self::$clients)) {
            return self::$clients[$clientId];
        }

        if (ClientMetadata::isMetadataUrl($clientId)) {
            return self::$clients[$clientId] = ClientMetadata::fetch($clientId);
        }

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE client_id = %s', self::clientsTable(), $clientId)); // phpcs:ignore WordPress.DB

        if ($row) {
            $row->redirect_uris = json_decode($row->redirect_uris, true) ?: [];
        }

        return self::$clients[$clientId] = $row ?: null;
    }

    /**
     * Keep a row for a client identified by a metadata document, so connections show its name.
     */
    public static function rememberClient(object $client): void
    {
        global $wpdb;

        $table  = self::clientsTable();
        $exists = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE client_id = %s', $table, $client->client_id)); // phpcs:ignore WordPress.DB
        $data   = ['name' => $client->name, 'redirect_uris' => wp_json_encode($client->redirect_uris)];

        if ($exists) {
            $wpdb->update($table, $data, ['id' => (int) $exists]);
        } else {
            $wpdb->insert($table, $data + ['client_id' => $client->client_id, 'created_at' => current_time('mysql', true)]);
        }
    }

    /**
     * Record that a client completed a connection. AI apps keep their client_id and reuse it, so a client
     * that has connected once is never pruned: deleting it breaks every later reconnect from that app.
     */
    public static function markAuthorized(string $clientId): void
    {
        global $wpdb;

        $wpdb->update(self::clientsTable(), ['authorized_at' => current_time('mysql', true)], ['client_id' => $clientId]);
    }

    /**
     * @return string The raw token. It is shown once and never stored.
     */
    public static function createToken(string $type, string $clientId, int $userId, string $preset, string $grantId, array $extra = []): string
    {
        global $wpdb;

        $raw = wp_generate_password(48, false);
        $ttl = ['code' => self::CODE_TTL, 'access' => self::ACCESS_TTL, 'refresh' => self::REFRESH_TTL][$type];

        $wpdb->insert(self::tokensTable(), [
            'type'           => $type,
            'token_hash'     => hash('sha256', $raw),
            'client_id'      => $clientId,
            'user_id'        => $userId,
            'preset'         => $preset,
            'grant_id'       => $grantId,
            'code_challenge' => $extra['code_challenge'] ?? '',
            'redirect_uri'   => $extra['redirect_uri'] ?? null,
            'expires_at'     => gmdate('Y-m-d H:i:s', time() + $ttl),
            'created_at'     => current_time('mysql', true),
        ]);

        return $raw;
    }

    public static function findToken(string $type, string $raw): ?object
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE token_hash = %s AND type = %s AND expires_at > %s', // phpcs:ignore WordPress.DB
            self::tokensTable(),
            hash('sha256', $raw),
            $type,
            current_time('mysql', true)
        ));

        return $row ?: null;
    }

    public static function delete(int $id): void
    {
        global $wpdb;

        $wpdb->delete(self::tokensTable(), ['id' => $id]);
    }

    /**
     * Record that a connection was used just now.
     *
     * The time goes on every token of the connection, not only the access token that was presented:
     * access tokens last an hour, so the time would otherwise vanish with each one. Written at most
     * once a minute, so a busy AI app does not cause a database write on every request.
     */
    public static function touchGrant(string $grantId): void
    {
        global $wpdb;

        if ($grantId === '') {
            return;
        }

        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET last_used_at = %s WHERE grant_id = %s AND (last_used_at IS NULL OR last_used_at < %s)', // phpcs:ignore WordPress.DB
            self::tokensTable(),
            current_time('mysql', true),
            $grantId,
            gmdate('Y-m-d H:i:s', time() - MINUTE_IN_SECONDS)
        ));
    }

    public static function revokeGrant(string $grantId): void
    {
        global $wpdb;

        $wpdb->delete(self::tokensTable(), ['grant_id' => $grantId]);
    }

    public static function revokeAll(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('DELETE FROM %i', self::tokensTable())); // phpcs:ignore WordPress.DB
    }

    /**
     * One row per approved connection, for the admin page.
     */
    public static function connections(): array
    {
        global $wpdb;

        $tokens  = self::tokensTable();
        $clients = self::clientsTable();

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.grant_id, t.client_id, t.user_id, t.preset, MIN(t.created_at) AS connected_at, MAX(t.last_used_at) AS last_used_at, c.name
             FROM %i t LEFT JOIN %i c ON c.client_id = t.client_id
             WHERE t.type <> 'code' AND t.expires_at > %s
             GROUP BY t.grant_id, t.client_id, t.user_id, t.preset, c.name
             ORDER BY connected_at DESC", // phpcs:ignore WordPress.DB
            $tokens,
            $clients,
            current_time('mysql', true)
        ));

        return array_map(static function ($row) {
            $user = get_userdata((int) $row->user_id);

            return [
                'grant_id'     => $row->grant_id,
                'client'       => $row->name ?: $row->client_id,
                'user'         => $user ? $user->display_name : '',
                'preset'       => $row->preset,
                'connected_at' => mysql2date('c', $row->connected_at . ' +00:00'),
                'last_used_at' => $row->last_used_at ? mysql2date('c', $row->last_used_at . ' +00:00') : null,
            ];
        }, $rows);
    }

    /**
     * Remove expired tokens, and registrations that never completed a connection within 30 days.
     */
    public static function prune(): void
    {
        global $wpdb;

        $tokens  = self::tokensTable();
        $clients = self::clientsTable();

        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires_at < %s', $tokens, current_time('mysql', true))); // phpcs:ignore WordPress.DB
        $wpdb->query($wpdb->prepare(
            'DELETE c FROM %i c LEFT JOIN %i t ON t.client_id = c.client_id WHERE t.id IS NULL AND c.authorized_at IS NULL AND c.created_at < %s', // phpcs:ignore WordPress.DB
            $clients,
            $tokens,
            gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)
        ));
    }
}
