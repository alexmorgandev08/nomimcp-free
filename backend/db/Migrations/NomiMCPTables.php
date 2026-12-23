<?php

use NomiMCP\Admin\Fixer;
use NomiMCP\Deps\BitApps\WPKit\Migration\Migration;

if (! defined('ABSPATH')) {
    exit;
}

final class NomiMCPTables extends Migration // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
{
    public const TABLES = ['activity_log', 'snapshots', 'oauth_clients', 'oauth_tokens'];

    public function up(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $p       = $wpdb->prefix . 'nomimcp_';

        dbDelta("CREATE TABLE {$p}activity_log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            client varchar(191) NOT NULL DEFAULT '',
            tool varchar(191) NOT NULL DEFAULT '',
            risk varchar(20) NOT NULL DEFAULT 'read',
            status varchar(20) NOT NULL DEFAULT 'running',
            undoable tinyint(1) NOT NULL DEFAULT 0,
            input longtext NULL,
            summary text NULL,
            error text NULL,
            undone_at datetime NULL,
            undone_by bigint(20) unsigned NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY risk_status (risk, status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$p}snapshots (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            activity_id bigint(20) unsigned NOT NULL,
            object_type varchar(40) NOT NULL DEFAULT '',
            object_id varchar(191) NOT NULL DEFAULT '',
            action varchar(40) NOT NULL DEFAULT '',
            data longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY activity_id (activity_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$p}oauth_clients (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            client_id varchar(191) NOT NULL,
            name varchar(191) NOT NULL DEFAULT '',
            redirect_uris text NOT NULL,
            created_at datetime NOT NULL,
            authorized_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY client_id (client_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$p}oauth_tokens (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            type varchar(10) NOT NULL,
            token_hash char(64) NOT NULL,
            client_id varchar(191) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            preset varchar(20) NOT NULL DEFAULT 'read_only',
            grant_id char(32) NOT NULL DEFAULT '',
            code_challenge varchar(128) NOT NULL DEFAULT '',
            redirect_uri text NULL,
            expires_at datetime NOT NULL,
            last_used_at datetime NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY grant_id (grant_id),
            KEY client_user (client_id, user_id)
        ) {$charset};");

        // Clients that already hold tokens have connected before, so the daily cleanup must keep them.
        // After both tables exist: on a new site the tokens table is only created above.
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB
            'UPDATE %i c SET c.authorized_at = c.created_at
             WHERE c.authorized_at IS NULL AND EXISTS (SELECT 1 FROM %i t WHERE t.client_id = c.client_id)',
            $p . 'oauth_clients',
            $p . 'oauth_tokens'
        ));
    }

    public function down(): void
    {
        global $wpdb;

        foreach (self::TABLES as $table) {
            $wpdb->query('DROP TABLE IF EXISTS `' . $wpdb->prefix . 'nomimcp_' . $table . '`'); // phpcs:ignore WordPress.DB
        }

        delete_post_meta_by_key('_nomimcp_modified');
        Fixer::removeRules();
    }
}
