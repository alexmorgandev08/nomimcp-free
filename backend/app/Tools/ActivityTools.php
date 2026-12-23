<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use NomiMCP\Activity\Undo;
use NomiMCP\Mcp\ToolRegistry;

final class ActivityTools
{
    public static function tools(): array
    {
        return [
            [
                'name'        => 'list_activity',
                'label'       => 'List activity',
                'description' => 'List recent actions AI assistants took on this site, with whether each can be undone.',
                'group'       => 'Undo',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => [
                    'limit'        => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'changes_only' => ['type' => 'boolean', 'default' => true, 'description' => 'Leave out read-only calls.'],
                ],
                'handler' => [self::class, 'list'],
            ],
            [
                'name'        => 'undo_action',
                'label'       => 'Undo action',
                'description' => 'Undo one earlier action by its activity_id, restoring what it changed. If the item was edited afterwards the undo is refused unless "force" is true.',
                'group'       => 'Undo',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => [
                    'activity_id' => ['type' => 'integer'],
                    'force'       => ['type' => 'boolean', 'default' => false],
                ],
                'required' => ['activity_id'],
                'handler'  => [self::class, 'undo'],
                // The undone entry itself records who undid it and when, so the undo adds no row of its own.
                'log'      => false,
                // Puts back the saved content as it was, including markup that only administrators may add.
                'keep_html' => true,
            ],
        ];
    }

    public static function list(array $in): array
    {
        $rows = self::query([
            'limit'        => min(50, max(1, (int) ($in['limit'] ?? 20))),
            'changes_only' => $in['changes_only'] ?? true,
            'user_id'      => current_user_can('manage_options') ? 0 : get_current_user_id(),
        ])['items'];

        return ['items' => array_map(static fn ($row) => array_diff_key($row, ['input' => 1]), $rows)];
    }

    public static function undo(array $in)
    {
        $id     = (int) ($in['activity_id'] ?? 0);
        $result = Undo::activity($id, !empty($in['force']));

        if (is_wp_error($result)) {
            return $result;
        }

        return ['undone' => $id];
    }

    /**
     * Shared by the MCP tool and the admin page.
     *
     * @param array{limit?:int,offset?:int,changes_only?:bool,user_id?:int,status?:string} $args
     *
     * @return array{items:array,total:int}
     */
    public static function query(array $args): array
    {
        global $wpdb;

        $where  = ['1=1'];
        $values = [];

        if (!empty($args['changes_only'])) {
            $where[] = "risk <> 'read'";
        }

        if (!empty($args['user_id'])) {
            $where[]  = 'user_id = %d';
            $values[] = (int) $args['user_id'];
        }

        if (!empty($args['status'])) {
            $where[]  = 'status = %s';
            $values[] = $args['status'];
        }

        // The conditions are fixed strings with placeholders; the values go through prepare().
        $sql    = 'FROM %i WHERE ' . implode(' AND ', $where);
        $values = array_merge([Recorder::logTable()], $values);
        $total  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$sql}", $values)); // phpcs:ignore WordPress.DB

        $values[] = (int) ($args['limit'] ?? 20);
        $values[] = (int) ($args['offset'] ?? 0);
        $rows     = $wpdb->get_results($wpdb->prepare("SELECT * {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", $values)); // phpcs:ignore WordPress.DB

        $tools = ToolRegistry::all();
        $items = array_map(static function ($row) use ($tools) {
            $user   = get_userdata((int) $row->user_id);
            $undoer = $row->undone_by ? get_userdata((int) $row->undone_by) : null;

            return [
                'id'       => (int) $row->id,
                'tool'     => $row->tool,
                // A tool of a plugin that is no longer active has no definition: its name, made readable, stands in.
                'label'    => (string) ($tools[$row->tool]['label'] ?? ucfirst(str_replace('_', ' ', $row->tool))),
                'risk'     => $row->risk,
                'status'   => $row->status,
                'summary'  => (string) ($row->summary ?: $row->error),
                'user'     => $user ? $user->display_name : '',
                'client'   => $row->client,
                'time'     => mysql2date('c', $row->created_at . ' +00:00'),
                'can_undo' => (bool) $row->undoable && $row->status === 'success',
                'input'    => json_decode((string) $row->input, true),
                'undone'   => $row->undone_at ? ['by' => $undoer ? $undoer->display_name : '', 'time' => mysql2date('c', $row->undone_at . ' +00:00')] : null,
            ];
        }, $rows);

        return ['items' => $items, 'total' => $total];
    }
}
