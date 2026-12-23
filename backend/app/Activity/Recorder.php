<?php

namespace NomiMCP\Activity;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\Settings;
use NomiMCP\Mcp\Connection;
use NomiMCP\Mcp\Redactor;

/**
 * Writes the activity log and the "before" snapshots that make undo possible.
 */
final class Recorder
{
    public const MARK_META = '_nomimcp_modified';

    private const MAX_LOGGED_STRING = 2000;

    private static ?int $current = null;

    /** @var int[] Post IDs snapshotted during the running activity. */
    private static array $touchedPosts = [];

    public static function logTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'nomimcp_activity_log';
    }

    public static function snapshotTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'nomimcp_snapshots';
    }

    /**
     * @param bool        $fullInput Log the input exactly, without shortening long strings.
     * @param null|string $client    App name, when the call is run on behalf of an earlier request.
     */
    public static function begin(string $tool, array $input, string $risk, bool $fullInput = false, ?string $client = null): int
    {
        global $wpdb;

        $wpdb->insert(
            self::logTable(),
            [
                'user_id'    => get_current_user_id(),
                'client'     => $client ?? self::clientName(),
                'tool'       => $tool,
                'risk'       => $risk,
                'status'     => 'running',
                'input'      => wp_json_encode($fullInput ? $input : self::trimForLog(Redactor::logInput($input))),
                'created_at' => current_time('mysql', true),
            ]
        );

        self::$current      = (int) $wpdb->insert_id;
        self::$touchedPosts = [];

        return self::$current;
    }

    /**
     * @param mixed $result Tool result or WP_Error.
     */
    public static function finish($result, string $summary = ''): void
    {
        global $wpdb;

        if (self::$current === null) {
            return;
        }

        $id       = self::$current;
        $snapshot = self::snapshotTable();

        foreach (array_unique(self::$touchedPosts) as $postId) {
            self::markPost((int) $postId);
        }

        $count   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE activity_id = %d", $snapshot, $id)); // phpcs:ignore WordPress.DB
        $isError = is_wp_error($result);

        $wpdb->update(
            self::logTable(),
            [
                'status'   => $isError ? 'error' : 'success',
                'undoable' => $count > 0 ? 1 : 0,
                'summary'  => $summary,
                'error'    => $isError ? $result->get_error_message() : null,
            ],
            ['id' => $id]
        );

        self::$current = null;
    }

    /**
     * Log a call that never ran or that we did not wrap (blocked calls, abilities of other plugins).
     */
    public static function logExternal(string $tool, array $input, string $risk, string $status, string $message = ''): void
    {
        global $wpdb;

        $wpdb->insert(
            self::logTable(),
            [
                'user_id'    => get_current_user_id(),
                'client'     => self::clientName(),
                'tool'       => $tool,
                'risk'       => $risk,
                'status'     => $status,
                'input'      => wp_json_encode(self::trimForLog(Redactor::logInput($input))),
                'error'      => $status === 'success' ? null : $message,
                'summary'    => $status === 'success' ? $message : '',
                'created_at' => current_time('mysql', true),
            ]
        );
    }

    public static function snapshot(string $type, $objectId, string $action, array $data = []): void
    {
        global $wpdb;

        if (self::$current === null) {
            return;
        }

        $wpdb->insert(
            self::snapshotTable(),
            [
                'activity_id' => self::$current,
                'object_type' => $type,
                'object_id'   => (string) $objectId,
                'action'      => $action,
                'data'        => wp_json_encode($data),
                'created_at'  => current_time('mysql', true),
            ],
            // Explicit formats: WordPress core marks any column named object_id as an integer.
            ['%d', '%s', '%s', '%s', '%s', '%s']
        );
    }

    /**
     * Snapshot the given fields of a post before changing them.
     *
     * Only the fields an action changes are stored, so undoing it leaves later changes to other fields alone.
     *
     * @param string[] $columns wp_posts column names.
     */
    public static function snapshotPost(int $postId, array $columns, string $action = 'update'): void
    {
        $post = get_post($postId, ARRAY_A);

        if (!$post) {
            return;
        }

        self::$touchedPosts[] = $postId;
        self::snapshot('post', $postId, $action, ['fields' => array_intersect_key($post, array_flip($columns))]);
    }

    /**
     * Remember the modified time a post has right after we touched it.
     *
     * If the time differs later, someone edited the post outside Nomi MCP, and undo warns before overwriting.
     */
    public static function markPost(int $postId): void
    {
        $post = get_post($postId);

        if ($post) {
            update_post_meta($postId, self::MARK_META, $post->post_modified_gmt);
        }
    }

    public static function snapshotCreatedPost(int $postId): void
    {
        self::$touchedPosts[] = $postId;
        self::snapshot('post', $postId, 'create');
    }

    /**
     * Snapshot post meta keys before changing them. Missing keys are stored as absent.
     */
    public static function snapshotMeta(int $postId, array $keys): void
    {
        $meta = [];

        foreach ($keys as $key) {
            $meta[$key] = metadata_exists('post', $postId, $key) ? get_post_meta($postId, $key, true) : null;
        }

        self::snapshot('meta', $postId, 'update', ['meta' => $meta, 'absent' => array_keys($meta, null, true)]);
    }

    public static function snapshotTerms(int $postId, string $taxonomy): void
    {
        $terms = wp_get_object_terms($postId, $taxonomy, ['fields' => 'ids']);

        self::snapshot('terms', $postId, 'assign', ['taxonomy' => $taxonomy, 'terms' => is_wp_error($terms) ? [] : $terms]);
    }

    public static function currentId(): ?int
    {
        return self::$current;
    }

    public static function clientName(): string
    {
        return Connection::name();
    }

    /**
     * Delete entries older than the retention window, with their snapshots.
     */
    public static function prune(): void
    {
        global $wpdb;

        $cutoff = gmdate('Y-m-d H:i:s', time() - Settings::retentionDays() * DAY_IN_SECONDS);
        $log    = self::logTable();
        $snap   = self::snapshotTable();

        $wpdb->query($wpdb->prepare("DELETE s FROM %i s JOIN %i l ON l.id = s.activity_id WHERE l.created_at < %s", $snap, $log, $cutoff)); // phpcs:ignore WordPress.DB
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE created_at < %s", $log, $cutoff)); // phpcs:ignore WordPress.DB
    }

    /**
     * Shorten long strings (post bodies, base64 uploads) so the log stays small.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function trimForLog($value)
    {
        if (\is_array($value)) {
            return array_map([self::class, 'trimForLog'], $value);
        }

        if (\is_string($value) && \strlen($value) > self::MAX_LOGGED_STRING) {
            return mb_strcut($value, 0, self::MAX_LOGGED_STRING) . sprintf(' … [%d bytes total]', \strlen($value));
        }

        return $value;
    }
}
