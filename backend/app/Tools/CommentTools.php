<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;

final class CommentTools
{
    public static function tools(): array
    {
        $id = ['id' => ['type' => 'integer', 'description' => 'Comment ID.']];

        return [
            [
                'name'        => 'list_comments',
                'label'       => 'List comments',
                'description' => 'List comments, newest first. Filter by status to find comments waiting for moderation.',
                'group'       => 'Comments',
                'risk'        => 'read',
                'cap'         => 'moderate_comments',
                'input'       => [
                    'status'   => ['type' => 'string', 'enum' => ['all', 'hold', 'approve', 'spam', 'trash'], 'default' => 'all'],
                    'post_id'  => ['type' => 'integer'],
                    'search'   => ['type' => 'string'],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler' => [self::class, 'list'],
            ],
            [
                'name'        => 'approve_comment',
                'label'       => 'Approve comment',
                'description' => 'Approve a comment so it shows on the site.',
                'group'       => 'Comments',
                'risk'        => 'write',
                'cap'         => 'moderate_comments',
                'input'       => $id,
                'required'    => ['id'],
                'handler'     => static fn (array $in) => self::setStatus($in, 'approve'),
            ],
            [
                'name'        => 'spam_comment',
                'label'       => 'Mark comment as spam',
                'description' => 'Mark a comment as spam. It is hidden, not deleted.',
                'group'       => 'Comments',
                'risk'        => 'write',
                'cap'         => 'moderate_comments',
                'input'       => $id,
                'required'    => ['id'],
                'handler'     => static fn (array $in) => self::setStatus($in, 'spam'),
            ],
            [
                'name'        => 'reply_comment',
                'label'       => 'Reply to comment',
                'description' => 'Post a public reply to a comment as the connected user.',
                'group'       => 'Comments',
                'risk'        => 'publish',
                'cap'         => 'moderate_comments',
                'input'       => $id + ['content' => ['type' => 'string']],
                'required'    => ['id', 'content'],
                'handler'     => [self::class, 'reply'],
            ],
        ];
    }

    public static function list(array $in): array
    {
        $perPage = min(50, max(1, (int) ($in['per_page'] ?? 20)));
        $args    = [
            'status'  => $in['status'] ?? 'all',
            'post_id' => (int) ($in['post_id'] ?? 0),
            'search'  => $in['search'] ?? '',
            'number'  => $perPage,
            'offset'  => (max(1, (int) ($in['page'] ?? 1)) - 1) * $perPage,
        ];

        return [
            'items' => array_map([self::class, 'item'], get_comments($args)),
            'total' => (int) get_comments(['count' => true, 'number' => 0, 'offset' => 0] + $args),
        ];
    }

    private static function setStatus(array $in, string $status)
    {
        $comment = get_comment((int) ($in['id'] ?? 0));

        if (!$comment || !current_user_can('edit_comment', $comment->comment_ID)) {
            return new WP_Error('nomimcp_not_found', __('Comment not found, or your role may not moderate it.', 'nomimcp'));
        }

        Recorder::snapshot('comment', $comment->comment_ID, 'status', ['status' => wp_get_comment_status($comment)]);

        if (!wp_set_comment_status($comment->comment_ID, $status)) {
            return new WP_Error('nomimcp_comment_failed', __('Could not change the comment status.', 'nomimcp'));
        }

        return self::item(get_comment($comment->comment_ID)) + ['_summary' => sprintf('Set comment by %s to %s', $comment->comment_author, $status)];
    }

    public static function reply(array $in)
    {
        $parent = get_comment((int) ($in['id'] ?? 0));

        if (!$parent || !current_user_can('edit_comment', $parent->comment_ID)) {
            return new WP_Error('nomimcp_not_found', __('Comment not found, or your role may not reply to it.', 'nomimcp'));
        }

        $user = wp_get_current_user();
        $id   = wp_new_comment(wp_slash([
            'comment_post_ID'      => (int) $parent->comment_post_ID,
            'comment_parent'       => (int) $parent->comment_ID,
            'comment_content'      => (string) $in['content'],
            'user_id'              => $user->ID,
            'comment_author'       => $user->display_name,
            'comment_author_email' => $user->user_email,
            'comment_author_url'   => $user->user_url,
        ]), true);

        if (is_wp_error($id)) {
            return $id;
        }

        Recorder::snapshot('comment', $id, 'create');

        return self::item(get_comment($id)) + ['_summary' => sprintf('Replied to %s', $parent->comment_author)];
    }

    private static function item(\WP_Comment $comment): array
    {
        return [
            'id'      => (int) $comment->comment_ID,
            'post_id' => (int) $comment->comment_post_ID,
            'post'    => get_the_title((int) $comment->comment_post_ID),
            'author'  => $comment->comment_author,
            'date'    => $comment->comment_date,
            'status'  => wp_get_comment_status($comment),
            'parent'  => (int) $comment->comment_parent,
            'content' => $comment->comment_content,
        ];
    }
}
