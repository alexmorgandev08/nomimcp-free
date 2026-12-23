<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\Settings;
use WP_Error;

/**
 * Read Mode: deep, read-only look into the site for administrators. The database schema, options, and any post,
 * term, user or comment with its meta. Nothing here can change the
 * site, and results pass through secret redaction like every other tool.
 */
final class ReadTools
{
    private const OBJECT_TYPES = ['post', 'term', 'user', 'comment'];

    public static function tools(): array
    {
        $base = ['group' => 'Read Mode', 'risk' => 'read', 'cap' => 'manage_options'];
        $type = ['type' => 'string', 'enum' => self::OBJECT_TYPES];

        return [
            // A multisite network keeps the tables of all its sites in one database.
            (is_multisite() ? ['cap' => 'manage_network_options'] : []) + $base + [
                'name'        => 'describe_database',
                'label'       => 'Describe database',
                'description' => 'Without "table": every table with its approximate row count and size. With "table": its columns (type, null, default, key) and indexes. Read only.',
                'input'       => ['table' => ['type' => 'string', 'description' => 'Full table name, such as wp_posts.']],
                'handler'     => [self::class, 'describe'],
            ],
            $base + [
                'name'        => 'list_options',
                'label'       => 'List options',
                'description' => 'Find WordPress options by name: name, whether it is autoloaded and its size. Transients are left out. Read only.',
                'input'       => [
                    'search'   => ['type' => 'string', 'description' => 'Part of the option name, such as "woocommerce_" or "theme_mods".'],
                    'autoload' => ['type' => 'boolean', 'description' => 'Only autoloaded options.'],
                    'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                ],
                'handler'     => [self::class, 'listOptions'],
            ],
            $base + [
                'name'        => 'get_options',
                'label'       => 'Get options',
                'description' => 'Read the values of up to 20 WordPress options by name. Secrets in them are hidden. Read only.',
                'input'       => ['names' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 20]],
                'required'    => ['names'],
                'handler'     => [self::class, 'getOptions'],
            ],
            $base + [
                'name'        => 'get_object',
                'label'       => 'Get object',
                'description' => 'Read one post (any type), term, user or comment with all its fields and meta. Read only.',
                'input'       => ['type' => $type, 'id' => ['type' => 'integer', 'minimum' => 1]],
                'required'    => ['type', 'id'],
                'handler'     => [self::class, 'getObject'],
            ],
            $base + [
                'name'        => 'query_objects',
                'label'       => 'Query objects',
                'description' => 'Search posts (any type and status), terms, users or comments, optionally by a meta key and value. Returns IDs and the main fields; use get_object for everything. Read only.',
                'input'       => [
                    'type'       => $type,
                    'search'     => ['type' => 'string'],
                    'post_type'  => ['type' => 'string', 'description' => 'Posts: post type, or "any".'],
                    'status'     => ['type' => 'string', 'description' => 'Posts: status, or "any". Comments: approve, hold, spam or trash.'],
                    'taxonomy'   => ['type' => 'string', 'description' => 'Terms: taxonomy.'],
                    'role'       => ['type' => 'string', 'description' => 'Users: role.'],
                    'meta_key'   => ['type' => 'string'],
                    'meta_value' => ['type' => 'string'],
                    'limit'      => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
                    'page'       => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ],
                'required'    => ['type'],
                'handler'     => [self::class, 'queryObjects'],
            ],
            [
                'name'        => 'enable_read_mode',
                'label'       => 'Switch on Read Mode',
                'description' => 'Switch on Read Mode for the whole site: from then on AI apps can only read, every tool that changes something is refused. '
                    . 'Use it before exploring a site you must not change. Only an administrator can switch it off again, on the Nomi MCP Permissions page.',
                'group'       => 'Read Mode',
                'risk'        => 'read',
                'cap'         => 'manage_options',
                'input'       => [],
                'handler'     => [self::class, 'enableReadMode'],
            ],
        ];
    }

    public static function describe(array $in)
    {
        global $wpdb;

        $tables = (array) $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $names  = array_column($tables, 'Name');
        $table  = trim((string) ($in['table'] ?? ''));

        if ($table === '') {
            return [
                'prefix'   => $wpdb->prefix,
                'database' => $wpdb->dbname,
                'tables'   => array_map(static fn ($row) => [
                    'name'    => $row['Name'],
                    'rows'    => (int) $row['Rows'],
                    'size_kb' => (int) round(((int) $row['Data_length'] + (int) $row['Index_length']) / 1024),
                    'engine'  => $row['Engine'],
                    'wp'      => strpos($row['Name'], $wpdb->prefix) === 0,
                ], $tables),
                '_summary' => sprintf('%d tables', \count($tables)),
            ];
        }

        if (!\in_array($table, $names, true)) {
            return new WP_Error('nomimcp_table', __('There is no table with that name. Call describe_database without "table" for the list.', 'nomimcp'));
        }

        $columns = (array) $wpdb->get_results($wpdb->prepare('SHOW FULL COLUMNS FROM %i', $table), ARRAY_A); // phpcs:ignore WordPress.DB
        $indexes = (array) $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $table), ARRAY_A); // phpcs:ignore WordPress.DB

        return [
            'table'    => $table,
            'columns'  => array_map(static fn ($c) => ['name' => $c['Field'], 'type' => $c['Type'], 'null' => $c['Null'] === 'YES', 'key' => $c['Key'], 'default' => $c['Default'], 'extra' => $c['Extra']], $columns),
            'indexes'  => array_map(static fn ($i) => ['name' => $i['Key_name'], 'column' => $i['Column_name'], 'unique' => !(int) $i['Non_unique'], 'seq' => (int) $i['Seq_in_index']], $indexes),
            '_summary' => sprintf('%s: %d columns', $table, \count($columns)),
        ];
    }

    public static function listOptions(array $in): array
    {
        global $wpdb;

        $where = ["option_name NOT LIKE '\\_transient\\_%%'", "option_name NOT LIKE '\\_site\\_transient\\_%%'"];
        $args  = [];

        if (($search = trim((string) ($in['search'] ?? ''))) !== '') {
            $where[] = 'option_name LIKE %s';
            $args[]  = '%' . $wpdb->esc_like($search) . '%';
        }

        if (!empty($in['autoload'])) {
            $where[] = "autoload IN ('yes', 'on', 'auto-on', 'auto')";
        }

        $limit  = min(200, max(1, (int) ($in['limit'] ?? 50)));
        // The conditions are fixed strings with placeholders; the values go through prepare().
        $sql    = 'SELECT option_name, autoload, LENGTH(option_value) AS size FROM %i WHERE ' . implode(' AND ', $where) . ' ORDER BY option_name LIMIT %d';
        $rows   = (array) $wpdb->get_results($wpdb->prepare($sql, array_merge([$wpdb->options], $args, [$limit])), ARRAY_A); // phpcs:ignore WordPress.DB

        return [
            'options'  => array_map(static fn ($r) => ['name' => $r['option_name'], 'autoload' => $r['autoload'], 'bytes' => (int) $r['size']], $rows),
            '_summary' => sprintf('%d options', \count($rows)),
        ];
    }

    public static function getOptions(array $in): array
    {
        $missing = new \stdClass();
        $values  = [];

        foreach (\array_slice(array_unique(array_map('strval', (array) ($in['names'] ?? []))), 0, 20) as $name) {
            $value         = get_option($name, $missing);
            $values[$name] = $value === $missing ? ['exists' => false] : ['exists' => true, 'value' => $value];
        }

        return ['options' => $values, '_summary' => sprintf('%d options', \count($values))];
    }

    public static function getObject(array $in)
    {
        $id = (int) ($in['id'] ?? 0);

        switch ((string) ($in['type'] ?? '')) {
            case 'post':
                $post = get_post($id);

                if (!$post) {
                    return new WP_Error('nomimcp_not_found', __('No post with that ID.', 'nomimcp'));
                }

                return ['type' => 'post', 'object' => $post->to_array(), 'meta' => self::meta(get_post_meta($id)), 'terms' => self::postTerms($post), '_summary' => sprintf('%s #%d', $post->post_type, $id)];

            case 'term':
                $term = get_term($id);

                if (!$term || is_wp_error($term)) {
                    return new WP_Error('nomimcp_not_found', __('No term with that ID.', 'nomimcp'));
                }

                return ['type' => 'term', 'object' => $term->to_array(), 'meta' => self::meta(get_term_meta($id)), '_summary' => sprintf('%s #%d', $term->taxonomy, $id)];

            case 'user':
                $user = get_userdata($id);

                // On multisite, accounts of other sites in the network are not this site's to read.
                if (!$user || (is_multisite() && !is_user_member_of_blog($id) && !current_user_can('manage_network_users'))) {
                    return new WP_Error('nomimcp_not_found', __('No user with that ID.', 'nomimcp'));
                }

                $data = (array) $user->data;
                unset($data['user_pass'], $data['user_activation_key']);
                $meta = get_user_meta($id);
                unset($meta['session_tokens']);

                return ['type' => 'user', 'object' => $data + ['roles' => $user->roles], 'meta' => self::meta($meta), '_summary' => sprintf('user #%d', $id)];

            case 'comment':
                $comment = get_comment($id);

                if (!$comment) {
                    return new WP_Error('nomimcp_not_found', __('No comment with that ID.', 'nomimcp'));
                }

                return ['type' => 'comment', 'object' => $comment->to_array(), 'meta' => self::meta(get_comment_meta($id)), '_summary' => sprintf('comment #%d', $id)];
        }

        return new WP_Error('nomimcp_type', __('Type must be post, term, user or comment.', 'nomimcp'));
    }

    public static function queryObjects(array $in)
    {
        $limit = min(100, max(1, (int) ($in['limit'] ?? 20)));
        $page  = max(1, (int) ($in['page'] ?? 1));
        $meta  = !empty($in['meta_key']) ? ['meta_key' => (string) $in['meta_key']] + (isset($in['meta_value']) && $in['meta_value'] !== '' ? ['meta_value' => (string) $in['meta_value']] : []) : [];
        $q     = (string) ($in['search'] ?? '');

        switch ((string) ($in['type'] ?? '')) {
            case 'post':
                $query = new \WP_Query($meta + [
                    'post_type'      => (string) ($in['post_type'] ?? 'any') ?: 'any',
                    'post_status'    => (string) ($in['status'] ?? 'any') ?: 'any',
                    's'              => $q,
                    'posts_per_page' => $limit,
                    'paged'          => $page,
                    'no_found_rows'  => false,
                ]);

                return [
                    'total'    => (int) $query->found_posts,
                    'items'    => array_map(static fn ($p) => ['id' => $p->ID, 'type' => $p->post_type, 'status' => $p->post_status, 'title' => $p->post_title, 'slug' => $p->post_name, 'date' => $p->post_date, 'modified' => $p->post_modified], $query->posts),
                    '_summary' => sprintf('%d of %d posts', \count($query->posts), $query->found_posts),
                ];

            case 'term':
                $terms = get_terms($meta + ['taxonomy' => (string) ($in['taxonomy'] ?? '') ?: get_taxonomies(), 'search' => $q, 'hide_empty' => false, 'number' => $limit, 'offset' => ($page - 1) * $limit]);

                if (is_wp_error($terms)) {
                    return $terms;
                }

                return ['items' => array_map(static fn ($t) => ['id' => $t->term_id, 'taxonomy' => $t->taxonomy, 'name' => $t->name, 'slug' => $t->slug, 'count' => $t->count, 'parent' => $t->parent], $terms), '_summary' => sprintf('%d terms', \count($terms))];

            case 'user':
                $query = new \WP_User_Query($meta + ['search' => $q !== '' ? '*' . $q . '*' : '', 'role' => (string) ($in['role'] ?? ''), 'number' => $limit, 'paged' => $page]);

                return [
                    'total'    => (int) $query->get_total(),
                    'items'    => array_map(static fn ($u) => ['id' => $u->ID, 'login' => $u->user_login, 'name' => $u->display_name, 'email' => $u->user_email, 'roles' => $u->roles, 'registered' => $u->user_registered], $query->get_results()),
                    '_summary' => sprintf('%d users', \count($query->get_results())),
                ];

            case 'comment':
                $comments = get_comments($meta + ['search' => $q, 'status' => (string) ($in['status'] ?? 'all') ?: 'all', 'number' => $limit, 'offset' => ($page - 1) * $limit]);

                return ['items' => array_map(static fn ($c) => ['id' => (int) $c->comment_ID, 'post' => (int) $c->comment_post_ID, 'author' => $c->comment_author, 'status' => wp_get_comment_status($c), 'date' => $c->comment_date, 'excerpt' => wp_trim_words($c->comment_content, 20)], $comments), '_summary' => sprintf('%d comments', \count($comments))];
        }

        return new WP_Error('nomimcp_type', __('Type must be post, term, user or comment.', 'nomimcp'));
    }

    public static function enableReadMode(): array
    {
        Settings::update(['read_mode' => true]);

        return ['read_mode' => true, '_summary' => 'Switched on Read Mode', 'note' => 'From now on only read tools work. An administrator can switch Read Mode off on the Nomi MCP Permissions page.'];
    }

    /**
     * Meta as single values where there is one, unserialized.
     */
    private static function meta(array $meta): array
    {
        $out = [];

        foreach ($meta as $key => $values) {
            $values    = array_map('maybe_unserialize', (array) $values);
            $out[$key] = \count($values) === 1 ? $values[0] : $values;
        }

        return $out;
    }

    private static function postTerms(\WP_Post $post): array
    {
        $out = [];

        foreach (get_object_taxonomies($post->post_type) as $taxonomy) {
            $terms = get_the_terms($post, $taxonomy);

            if ($terms && !is_wp_error($terms)) {
                $out[$taxonomy] = array_map(static fn ($t) => ['id' => $t->term_id, 'name' => $t->name], $terms);
            }
        }

        return $out;
    }
}
