<?php
/**
 * Plugin Name:       Nomi MCP
 * Plugin URI:        https://wordpress.org/plugins/nomimcp/
 * Description:       Let Claude, ChatGPT, Cursor and other AI assistants run your site over MCP. Every change is logged and can be undone in one click.
 * Version:           0.0.1
 * Author:            CodeNomi
 * Author URI:        https://profiles.wordpress.org/alexmorgandev/
 * Text Domain:       nomimcp
 * Requires PHP:      8.0
 * Requires at least: 7.0
 * Requires Plugins:  mcp-adapter
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once plugin_dir_path(__FILE__) . 'backend/bootstrap.php';
