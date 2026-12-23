<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;
use WP_Post;
use WP_Query;

/**
 * Posts and pages: list, get, create (always draft), update, trash, publish.
 */
final class PostTools
{
    public static function tools(): array
    {
        $tools = [];

        foreach (['post' => ['post', 'posts', 'Posts'], 'page' => ['page', 'pages', 'Pages']] as $type => [$one, $many, $group]) {
            $typeObject = get_post_type_object($type);
            $caps       = $typeObject ? $typeObject->cap : (object) ['edit_posts' => 'edit_posts', 'publish_posts' => 'publish_posts', 'delete_posts' => 'delete_posts'];

            $writeFields = [
                'title'   => ['type' => 'string'],
                'content' => ['type' => 'string', 'description' => 'Body as block markup or HTML.'],
                'excerpt' => ['type' => 'string'],
                'slug'    => ['type' => 'string'],
            ];

            if ($type === 'post') {
                $writeFields['categories'] = ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Category IDs. Replaces the current categories.'];
                $writeFields['tags']       = ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Tag names. Replaces the current tags.'];
            } else {
                $writeFields['parent'] = ['type' => 'integer', 'description' => 'Parent page ID, 0 for none.'];
            }

            $idField = ['id' => ['type' => 'integer', 'description' => "ID of the {$one}."]];

            $tools[] = [
                'name'        => "list_{$many}",
                'label'       => "List {$many}",
                'description' => "List {$many} with title, status and dates. Use get_{$one} for the full content.",
                'group'       => $group,
                'risk'        => 'read',
                'cap'         => $caps->edit_posts,
                'input'       => [
                    'status'   => ['type' => 'string', 'enum' => ['any', 'publish', 'draft', 'pending', 'future', 'private', 'trash'], 'default' => 'any'],
                    'search'   => ['type' => 'string'],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                    'orderby'  => ['type' => 'string', 'enum' => ['date', 'modified', 'title'], 'default' => 'date'],
                    'order'    => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'desc'],
                ],
                'handler' => static fn (array $in) => self::list($type, $in),
            ];

            $tools[] = [
                'name'        => "get_{$one}",
                'label'       => "Get {$one}",
                'description' => "Get one {$one} with its full content, status, link and terms.",
                'group'       => $group,
                'risk'        => 'read',
                'cap'         => $caps->edit_posts,
                'input'       => $idField,
                'required'    => ['id'],
                'handler'     => static fn (array $in) => self::get($type, $in),
            ];

            $tools[] = [
                'name'        => "create_{$one}",
                'label'       => "Create {$one}",
                'description' => "Create a {$one}. It is always saved as a draft; call publish_{$one} to make it live.",
                'group'       => $group,
                'risk'        => 'write',
                'cap'         => $caps->edit_posts,
                'input'       => $writeFields,
                'required'    => ['title'],
                'handler'     => static fn (array $in) => self::create($type, $in),
            ];

            $tools[] = [
                'name'        => "update_{$one}",
                'label'       => "Update {$one}",
                'description' => "Change fields of a {$one}. Only the fields you send are changed. Status can be moved to draft or pending here; use publish_{$one} to publish.",
                'group'       => $group,
                'risk'        => 'write',
                'cap'         => $caps->edit_posts,
                'input'       => $idField + $writeFields + ['status' => ['type' => 'string', 'enum' => ['draft', 'pending']]],
                'required'    => ['id'],
                'handler'     => static fn (array $in) => self::update($type, $in),
            ];

            $tools[] = [
                'name'        => "trash_{$one}",
                'label'       => "Trash {$one}",
                'description' => "Move a {$one} to the trash. Nothing is deleted permanently.",
                'group'       => $group,
                'risk'        => 'write',
                'cap'         => $caps->delete_posts,
                'input'       => $idField,
                'required'    => ['id'],
                'handler'     => static fn (array $in) => self::trash($type, $in),
            ];

            $tools[] = [
                'name'        => "publish_{$one}",
                'label'       => "Publish {$one}",
                'description' => "Publish a {$one} so visitors can see it, or schedule it by passing a future date.",
                'group'       => $group,
                'risk'        => 'publish',
                'cap'         => $caps->publish_posts,
                'input'       => $idField + ['date' => ['type' => 'string', 'description' => 'Optional publish time in site time, "YYYY-MM-DD HH:MM:SS". A future time schedules the post.']],
                'required'    => ['id'],
                'handler'     => static fn (array $in) => self::publish($type, $in),
            ];
        }

        return $tools;
    }

    public static function summary(WP_Post $post): array
    {
        return [
            'id'       => $post->ID,
            'title'    => get_the_title($post),
            'status'   => $post->post_status,
            'date'     => $post->post_date,
            'modified' => $post->post_modified,
            'author'   => get_the_author_meta('display_name', (int) $post->post_author),
            'link'     => get_permalink($post),
        ];
    }

    /**
     * Load a post of the expected type that the current user may act on.
     *
     * @return WP_Post|WP_Error
     */
    public static function find(string $type, $id, string $cap = 'edit_post')
    {
        $post = get_post((int) $id);

        if (!$post || $post->post_type !== $type) {
            /* translators: 1: post type, 2: ID */
            return new WP_Error('nomimcp_not_found', sprintf(__('No %1$s found with ID %2$d.', 'nomimcp'), $type, (int) $id));
        }

        if (!current_user_can($cap, $post->ID)) {
            return new WP_Error('nomimcp_cap', __('Your WordPress role does not allow this for that item.', 'nomimcp'));
        }

        return $post;
    }

    private static function list(string $type, array $in): array
    {
        $status = $in['status'] ?? 'any';
        $query  = new WP_Query([
            'post_type'      => $type,
            'post_status'    => $status === 'any' ? ['publish', 'draft', 'pending', 'future', 'private'] : $status,
            's'              => $in['search'] ?? '',
            'posts_per_page' => min(50, max(1, (int) ($in['per_page'] ?? 20))),
            'paged'          => max(1, (int) ($in['page'] ?? 1)),
            'orderby'        => $in['orderby'] ?? 'date',
            'order'          => strtoupper($in['order'] ?? 'desc'),
            'perm'           => 'editable',
        ]);

        return [
            'items'       => array_map([self::class, 'summary'], $query->posts),
            'total'       => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
        ];
    }

    private static function get(string $type, array $in)
    {
        $post = self::find($type, $in['id'] ?? 0);

        if (is_wp_error($post)) {
            return $post;
        }

        $data = self::summary($post) + [
            'slug'           => $post->post_name,
            'content'        => $post->post_content,
            'excerpt'        => $post->post_excerpt,
            'parent'         => $post->post_parent,
            'featured_media' => (int) get_post_thumbnail_id($post),
            'edit_link'      => get_edit_post_link($post, 'raw'),
        ];

        if ($type === 'post') {
            $data['categories'] = self::terms($post->ID, 'category');
            $data['tags']       = self::terms($post->ID, 'post_tag');
        }

        return $data;
    }

    private static function create(string $type, array $in)
    {
        $id = wp_insert_post(wp_slash(self::fields($in) + ['post_type' => $type, 'post_status' => 'draft']), true);

        if (is_wp_error($id)) {
            return $id;
        }

        Recorder::snapshotCreatedPost($id);
        self::setTerms($id, $in, false);

        $post = get_post($id);

        return self::summary($post) + [
            'edit_link' => get_edit_post_link($post, 'raw'),
            '_summary'  => sprintf('Created draft "%s"', $post->post_title),
        ];
    }

    private static function update(string $type, array $in)
    {
        $post = self::find($type, $in['id'] ?? 0);

        if (is_wp_error($post)) {
            return $post;
        }

        $fields = self::fields($in);

        if (isset($in['status']) && \in_array($in['status'], ['draft', 'pending'], true)) {
            $fields['post_status'] = $in['status'];
        }

        if ($fields) {
            Recorder::snapshotPost($post->ID, array_keys($fields));
            $result = wp_update_post(wp_slash($fields + ['ID' => $post->ID]), true);

            if (is_wp_error($result)) {
                return $result;
            }
        }

        self::setTerms($post->ID, $in, true);

        $post = get_post($post->ID);

        return self::summary($post) + ['_summary' => sprintf('Updated "%s"', $post->post_title)];
    }

    private static function trash(string $type, array $in)
    {
        $post = self::find($type, $in['id'] ?? 0, 'delete_post');

        if (is_wp_error($post)) {
            return $post;
        }

        if ($post->post_status === 'trash') {
            return new WP_Error('nomimcp_in_trash', __('This item is already in the trash.', 'nomimcp'));
        }

        Recorder::snapshotPost($post->ID, ['post_status', 'post_name'], 'trash');

        if (!wp_trash_post($post->ID)) {
            return new WP_Error('nomimcp_trash_failed', __('Could not move the item to the trash.', 'nomimcp'));
        }

        return ['id' => $post->ID, 'status' => 'trash', '_summary' => sprintf('Trashed "%s"', $post->post_title)];
    }

    private static function publish(string $type, array $in)
    {
        $post = self::find($type, $in['id'] ?? 0, 'publish_post');

        if (is_wp_error($post)) {
            return $post;
        }

        if ($post->post_status === 'trash') {
            return new WP_Error('nomimcp_in_trash', __('This item is in the trash. Restore it first.', 'nomimcp'));
        }

        $fields = ['ID' => $post->ID, 'post_status' => 'publish'];

        if (!empty($in['date'])) {
            $timestamp = strtotime($in['date']);

            if (!$timestamp) {
                return new WP_Error('nomimcp_bad_date', __('The date could not be read. Use "YYYY-MM-DD HH:MM:SS".', 'nomimcp'));
            }

            $fields['post_date']     = gmdate('Y-m-d H:i:s', $timestamp);
            $fields['post_date_gmt'] = get_gmt_from_date($fields['post_date']);
            $fields['edit_date']     = true;
        }

        Recorder::snapshotPost($post->ID, ['post_status', 'post_date', 'post_date_gmt']);
        $result = wp_update_post(wp_slash($fields), true);

        if (is_wp_error($result)) {
            return $result;
        }

        $post = get_post($post->ID);
        $verb = $post->post_status === 'future' ? 'Scheduled' : 'Published';

        return self::summary($post) + ['_summary' => sprintf('%s "%s"', $verb, $post->post_title)];
    }

    private static function fields(array $in): array
    {
        $map    = ['title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'slug' => 'post_name', 'parent' => 'post_parent'];
        $fields = [];

        foreach ($map as $key => $column) {
            if (isset($in[$key])) {
                $fields[$column] = $key === 'parent' ? (int) $in[$key] : (string) $in[$key];
            }
        }

        return $fields;
    }

    private static function setTerms(int $postId, array $in, bool $snapshot): void
    {
        foreach (['categories' => 'category', 'tags' => 'post_tag'] as $key => $taxonomy) {
            if (!isset($in[$key]) || !\is_array($in[$key]) || !is_object_in_taxonomy(get_post_type($postId), $taxonomy)) {
                continue;
            }

            if ($snapshot) {
                Recorder::snapshotTerms($postId, $taxonomy);
            }

            $terms = $key === 'categories' ? array_map('intval', $in[$key]) : array_map('strval', $in[$key]);
            wp_set_object_terms($postId, $terms, $taxonomy);
        }
    }

    private static function terms(int $postId, string $taxonomy): array
    {
        $terms = get_the_terms($postId, $taxonomy);

        if (!$terms || is_wp_error($terms)) {
            return [];
        }

        return array_map(static fn ($term) => ['id' => $term->term_id, 'name' => $term->name], array_values($terms));
    }
}
