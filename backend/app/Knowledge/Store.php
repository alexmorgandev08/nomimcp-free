<?php

namespace NomiMCP\Knowledge;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;
use WP_Post;

/**
 * Storage for what AI apps should know about this site: skills, memories and design systems.
 * Each is a private post type, so WordPress handles trash, revisions-free storage and export.
 */
final class Store
{
    public const SKILL = 'nomimcp_skill';

    public const MEMORY = 'nomimcp_memory';

    public const DESIGN = 'nomimcp_design';

    public const MAX_CONTENT = 20000;

    public static function register(): void
    {
        foreach ([self::SKILL => 'Skills', self::MEMORY => 'Memories', self::DESIGN => 'Designs'] as $type => $label) {
            register_post_type($type, [
                'label'           => 'Nomi MCP ' . $label,
                'public'          => false,
                'show_ui'         => false,
                'show_in_rest'    => false,
                'can_export'      => true,
                'supports'        => ['title', 'editor', 'excerpt', 'author'],
                'capability_type' => 'post',
                'map_meta_cap'    => true,
            ]);
        }
    }

    /**
     * Create or update an item, with undo.
     *
     * @return int|WP_Error Post ID.
     */
    public static function save(string $type, int $id, array $fields, array $meta = [])
    {
        if (isset($fields['post_content']) && \strlen($fields['post_content']) > self::MAX_CONTENT) {
            /* translators: %d: number of characters */
            return new WP_Error('nomimcp_too_long', sprintf(__('The content is longer than %d characters. Shorten it or split it.', 'nomimcp'), self::MAX_CONTENT));
        }

        if ($id) {
            $post = self::find($type, $id);

            if (is_wp_error($post)) {
                return $post;
            }

            Recorder::snapshotPost($id, array_keys($fields));
            Recorder::snapshotMeta($id, array_keys($meta));
            $saved = wp_update_post(wp_slash($fields + ['ID' => $id]), true);
        } else {
            $saved = wp_insert_post(wp_slash($fields + ['post_type' => $type, 'post_status' => 'publish', 'post_author' => get_current_user_id()]), true);

            if (!is_wp_error($saved)) {
                Recorder::snapshotCreatedPost($saved);
            }
        }

        if (is_wp_error($saved)) {
            return $saved;
        }

        foreach ($meta as $key => $value) {
            update_post_meta($saved, $key, wp_slash($value));
        }

        return (int) $saved;
    }

    /**
     * @return true|WP_Error
     */
    public static function trash(string $type, int $id)
    {
        $post = self::find($type, $id);

        if (is_wp_error($post)) {
            return $post;
        }

        Recorder::snapshotPost($id, ['post_status', 'post_name'], 'trash');

        return wp_trash_post($id) ? true : new WP_Error('nomimcp_trash_failed', __('Could not remove the item.', 'nomimcp'));
    }

    /**
     * @return WP_Post|WP_Error
     */
    public static function find(string $type, int $id)
    {
        $post = get_post($id);

        if (!$post || $post->post_type !== $type || $post->post_status === 'trash') {
            return new WP_Error('nomimcp_not_found', __('Not found. Use the matching list tool to see the IDs.', 'nomimcp'));
        }

        return $post;
    }

    /**
     * @return WP_Post[]
     */
    public static function all(string $type, array $args = []): array
    {
        return get_posts($args + ['post_type' => $type, 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC']);
    }
}
