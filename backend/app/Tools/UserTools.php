<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Read-only user information. There are no tools that create or change users.
 */
final class UserTools
{
    public static function tools(): array
    {
        return [
            [
                'name'        => 'list_users',
                'label'       => 'List users',
                'description' => 'List site users with their roles. Read only.',
                'group'       => 'Users',
                'risk'        => 'read',
                'cap'         => 'list_users',
                'input'       => [
                    'role'     => ['type' => 'string'],
                    'search'   => ['type' => 'string'],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'handler' => [self::class, 'list'],
            ],
            [
                'name'        => 'get_user',
                'label'       => 'Get user',
                'description' => 'Get one user: name, roles, registration date and post count. Read only.',
                'group'       => 'Users',
                'risk'        => 'read',
                'cap'         => 'list_users',
                'input'       => ['id' => ['type' => 'integer']],
                'required'    => ['id'],
                'handler'     => [self::class, 'get'],
            ],
        ];
    }

    public static function list(array $in): array
    {
        $query = new \WP_User_Query([
            'role'    => $in['role'] ?? '',
            'search'  => empty($in['search']) ? '' : '*' . $in['search'] . '*',
            'number'  => min(50, max(1, (int) ($in['per_page'] ?? 20))),
            'paged'   => max(1, (int) ($in['page'] ?? 1)),
            'orderby' => 'registered',
            'order'   => 'DESC',
        ]);

        return ['items' => array_map([self::class, 'item'], $query->get_results()), 'total' => (int) $query->get_total()];
    }

    public static function get(array $in)
    {
        $user = get_userdata((int) ($in['id'] ?? 0));

        if (!$user) {
            return new WP_Error('nomimcp_not_found', __('User not found.', 'nomimcp'));
        }

        return self::item($user) + ['post_count' => (int) count_user_posts($user->ID), 'url' => $user->user_url];
    }

    private static function item(\WP_User $user): array
    {
        return [
            'id'           => $user->ID,
            'login'        => $user->user_login,
            'display_name' => $user->display_name,
            'email'        => $user->user_email,
            'roles'        => array_values($user->roles),
            'registered'   => $user->user_registered,
        ];
    }
}
