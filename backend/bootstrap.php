<?php

use NomiMCP\Dotenv;
use NomiMCP\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// Version-aware autoloader: shares one copy of each library with other plugins.
require_once __DIR__ . '/../vendor/autoload_packages.php';

Dotenv::load(plugin_dir_path(__DIR__) . '.env');

Plugin::load();
