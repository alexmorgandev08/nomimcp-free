<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Access to the WordPress filesystem API, for the few files the plugin writes.
 */
final class Files
{
    /**
     * @return \WP_Filesystem_Base|WP_Error
     */
    public static function system()
    {
        global $wp_filesystem;

        require_once ABSPATH . 'wp-admin/includes/file.php';

        if (!$wp_filesystem && !WP_Filesystem()) {
            return new WP_Error('nomimcp_fs', __('WordPress cannot write to the file system directly on this host.', 'nomimcp'));
        }

        return $wp_filesystem;
    }

    /**
     * @return true|WP_Error
     */
    public static function put(string $path, string $contents)
    {
        $fs = self::system();

        if (is_wp_error($fs)) {
            return $fs;
        }

        return $fs->put_contents($path, $contents, FS_CHMOD_FILE)
            ? true
            : new WP_Error('nomimcp_fs', sprintf(/* translators: %s: file name */ __('Could not write %s.', 'nomimcp'), basename($path)));
    }
}
