<?php

use NomiMCP\Config;
use NomiMCP\Deps\BitApps\WPKit\Migration\Migration;

if (! defined('ABSPATH')) {
    exit;
}

final class NomiMCPOptions extends Migration
{
    public function up(): void
    {
        Config::updateOption('db_version', Config::DB_VERSION, true);
        Config::updateOption('installed', time(), true);
        Config::updateOption('version', Config::VERSION, true);
    }

    public function down(): void
    {
        global $wpdb;

        foreach (['db_version', 'installed', 'version', 'settings'] as $option) {
            Config::deleteOption($option);
        }

        foreach (['nomimcp_site_instructions', 'nomimcp_disabled_skills', 'nomimcp_active_design'] as $option) {
            delete_option($option);
        }

        // Skills, memories and design systems saved on this site, with their meta.
        $types = [\NomiMCP\Knowledge\Store::SKILL, \NomiMCP\Knowledge\Store::MEMORY, \NomiMCP\Knowledge\Store::DESIGN];
        $ids   = $wpdb->get_col($wpdb->prepare('SELECT ID FROM %i WHERE post_type IN (%s, %s, %s)', $wpdb->posts, ...$types)); // phpcs:ignore WordPress.DB

        foreach ($ids as $id) {
            wp_delete_post((int) $id, true);
        }

        // JSON-LD blocks added with save_custom_schema: only this plugin prints them.
        delete_post_meta_by_key(\NomiMCP\Seo\SchemaTools::CUSTOM_META);

        // Application Passwords made on the Connect page. Without this plugin they would no longer be limited to the
        // MCP server address, so they are revoked rather than left working.
        \NomiMCP\Mcp\AppPasswords::revokeAll();
        delete_metadata('user', 0, 'nomimcp_chats', '', true);
    }
}
