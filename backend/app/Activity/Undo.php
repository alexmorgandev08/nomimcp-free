<?php

namespace NomiMCP\Activity;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\ToolRegistry;
use WP_Error;

/**
 * Reverts an activity by replaying its snapshots, newest first.
 */
final class Undo
{
    /**
     * @return true|WP_Error
     */
    public static function activity(int $activityId, bool $force = false)
    {
        global $wpdb;

        $log      = Recorder::logTable();
        $activity = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $log, $activityId)); // phpcs:ignore WordPress.DB

        if (!$activity) {
            return new WP_Error('nomimcp_undo_missing', __('Activity not found. It may be older than the history window.', 'nomimcp'));
        }

        if ($activity->status === 'undone') {
            return new WP_Error('nomimcp_undo_done', __('This action was already undone.', 'nomimcp'));
        }

        if (!$activity->undoable) {
            return new WP_Error('nomimcp_undo_none', __('This action changed nothing that can be undone.', 'nomimcp'));
        }

        if ((int) $activity->user_id !== get_current_user_id() && !current_user_can('manage_options')) {
            return new WP_Error('nomimcp_undo_cap', __('Only an administrator can undo actions made by another user.', 'nomimcp'));
        }

        // Undoing changes the same things as the action did, so it takes the same capability.
        $cap = ToolRegistry::all()[$activity->tool]['cap'] ?? '';

        if ($cap !== '' && !current_user_can($cap)) {
            return new WP_Error('nomimcp_undo_cap', __('Your WordPress role does not allow undoing this action.', 'nomimcp'));
        }

        $snapshots = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE activity_id = %d ORDER BY id DESC', Recorder::snapshotTable(), $activityId)); // phpcs:ignore WordPress.DB

        if (!$force) {
            $conflict = self::findConflict($snapshots);

            if ($conflict) {
                return $conflict;
            }
        }

        foreach ($snapshots as $snapshot) {
            $result = self::revert($snapshot->object_type, $snapshot->object_id, $snapshot->action, json_decode($snapshot->data, true) ?: []);

            if (is_wp_error($result)) {
                return $result;
            }

            if ($snapshot->object_type === 'post') {
                Recorder::markPost((int) $snapshot->object_id);
            }
        }

        $wpdb->update(
            $log,
            ['status' => 'undone', 'undone_at' => current_time('mysql', true), 'undone_by' => get_current_user_id()],
            ['id' => $activityId]
        );

        return true;
    }

    /**
     * Undo every undoable action since a moment in time, newest first.
     *
     * @return array{undone:int[],failed:array<int,string>}
     */
    public static function since(string $sinceGmt): array
    {
        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE created_at >= %s AND undoable = 1 AND status = 'success' ORDER BY id DESC", // phpcs:ignore WordPress.DB
            Recorder::logTable(),
            $sinceGmt
        ));

        $report = ['undone' => [], 'failed' => []];

        foreach ($ids as $id) {
            // A later action on the same object was just undone, so "changed since" is expected here.
            $result = self::activity((int) $id, true);

            if (is_wp_error($result)) {
                $report['failed'][(int) $id] = $result->get_error_message();
            } else {
                $report['undone'][] = (int) $id;
            }
        }

        return $report;
    }

    private static function findConflict(array $snapshots): ?WP_Error
    {
        foreach ($snapshots as $snapshot) {
            if ($snapshot->object_type !== 'post') {
                /**
                 * Report that an object of an add-on's snapshot type changed after the action.
                 *
                 * @param null|WP_Error $conflict
                 * @param object        $snapshot Row of the snapshots table.
                 */
                $conflict = apply_filters('nomimcp_undo_conflict', null, $snapshot);

                if ($conflict instanceof WP_Error) {
                    return $conflict;
                }

                continue;
            }

            $post = get_post((int) $snapshot->object_id);
            $mark = $post ? get_post_meta($post->ID, Recorder::MARK_META, true) : '';

            if ($post && $mark && $post->post_modified_gmt !== $mark) {
                return new WP_Error(
                    'nomimcp_undo_conflict',
                    /* translators: %s: post title */
                    sprintf(__('"%s" was edited outside Nomi MCP after this action. Undoing may overwrite those edits. Pass force to undo anyway.', 'nomimcp'), $post->post_title),
                    ['conflict' => true]
                );
            }
        }

        return null;
    }

    /**
     * @return true|WP_Error
     */
    private static function revert(string $type, string $objectId, string $action, array $data)
    {
        switch ($type . ':' . $action) {
            case 'post:update':
                $result = wp_update_post(wp_slash(array_merge($data['fields'] ?? [], ['ID' => (int) $objectId, 'edit_date' => true])), true);

                return is_wp_error($result) ? $result : true;

            case 'post:create':
                if (!get_post((int) $objectId)) {
                    return true;
                }

                // Media has no trash by default, so an undone upload is removed together with its files.
                $deleted = get_post_type((int) $objectId) === 'attachment'
                    ? wp_delete_attachment((int) $objectId, true)
                    : wp_trash_post((int) $objectId);

                return $deleted ? true : new WP_Error('nomimcp_undo_failed', __('Could not remove the created item.', 'nomimcp'));

            case 'post:trash':
                if (get_post_status((int) $objectId) === 'trash') {
                    wp_untrash_post((int) $objectId);
                }

                $result = wp_update_post(wp_slash(array_merge($data['fields'] ?? [], ['ID' => (int) $objectId, 'edit_date' => true])), true);

                return is_wp_error($result) ? $result : true;

            case 'meta:update':
                foreach ($data['meta'] ?? [] as $key => $value) {
                    if (\in_array($key, $data['absent'] ?? [], true)) {
                        delete_post_meta((int) $objectId, $key);
                    } else {
                        update_post_meta((int) $objectId, $key, wp_slash($value));
                    }
                }

                return true;

            case 'terms:assign':
                $result = wp_set_object_terms((int) $objectId, array_map('intval', $data['terms'] ?? []), $data['taxonomy']);

                return is_wp_error($result) ? $result : true;

            case 'term:create':
                $result = wp_delete_term((int) $objectId, $data['taxonomy']);

                return is_wp_error($result) ? $result : true;

            case 'comment:status':
                // The snapshot holds wp_get_comment_status() names; wp_set_comment_status() wants its own.
                $status = ['unapproved' => 'hold', 'approved' => 'approve'][$data['status']] ?? $data['status'];

                if (wp_get_comment_status((int) $objectId) === $data['status']) {
                    return true;
                }

                return wp_set_comment_status((int) $objectId, $status)
                    ? true
                    : new WP_Error('nomimcp_undo_failed', __('Could not change the comment back.', 'nomimcp'));

            case 'comment:create':
                wp_trash_comment((int) $objectId);

                return true;

            case 'menu:update':
                return self::restoreMenu((int) $objectId, $data['items'] ?? []);

            case 'option:update':
                // Lists of active plugins need activation hooks; an add-on handles those.
                if (!empty($data['plugins'])) {
                    break;
                }

                if (empty($data['exists'])) {
                    delete_option($objectId);
                } else {
                    update_option($objectId, $data['value']);
                }

                return true;
        }

        /**
         * Revert a snapshot type that an add-on records.
         *
         * @param null|true|WP_Error $result Return true or WP_Error when the type is handled.
         */
        $result = apply_filters('nomimcp_revert', null, $type, $objectId, $action, $data);

        if ($result !== null) {
            return $result;
        }

        return new WP_Error('nomimcp_undo_unknown', __('This kind of change cannot be undone by this version of the plugin.', 'nomimcp'));
    }

    /**
     * Put a menu back to the item list it had before. Removed items are recreated, so child links are remapped.
     *
     * @return true|WP_Error
     */
    private static function restoreMenu(int $menuId, array $items)
    {
        if (!wp_get_nav_menu_object($menuId)) {
            return new WP_Error('nomimcp_undo_failed', __('The menu no longer exists.', 'nomimcp'));
        }

        $wanted  = array_column($items, null, 'id');
        $current = wp_get_nav_menu_items($menuId, ['post_status' => 'any']) ?: [];

        foreach ($current as $item) {
            if (!isset($wanted[$item->ID])) {
                wp_delete_post($item->ID, true);
            }
        }

        $idMap = [];

        // Parents come before children in menu order, so their new IDs are known in time.
        foreach ($items as $item) {
            $existingId = get_post($item['id']) ? $item['id'] : 0;
            $parent     = (int) $item['parent'];

            $newId = wp_update_nav_menu_item($menuId, $existingId, [
                'menu-item-title'     => $item['title'],
                'menu-item-url'       => $item['url'],
                'menu-item-type'      => $item['type'],
                'menu-item-object'    => $item['object'],
                'menu-item-object-id' => $item['object_id'],
                'menu-item-parent-id' => $idMap[$parent] ?? $parent,
                'menu-item-position'  => $item['position'],
                'menu-item-target'    => $item['target'],
                'menu-item-classes'   => $item['classes'],
                'menu-item-status'    => 'publish',
            ]);

            if (is_wp_error($newId)) {
                return $newId;
            }

            $idMap[$item['id']] = (int) $newId;
        }

        return true;
    }
}
