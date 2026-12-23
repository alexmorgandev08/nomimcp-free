<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;

final class TaxonomyTools
{
    private const TAXONOMIES = ['category', 'post_tag'];

    public static function tools(): array
    {
        $listInput = [
            'search'   => ['type' => 'string'],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
        ];
        $taxonomy = ['type' => 'string', 'enum' => self::TAXONOMIES, 'description' => '"category" or "post_tag".'];

        return [
            [
                'name'        => 'list_categories',
                'label'       => 'List categories',
                'description' => 'List post categories with their IDs and post counts.',
                'group'       => 'Taxonomy',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $listInput,
                'handler'     => static fn (array $in) => self::list('category', $in),
            ],
            [
                'name'        => 'list_tags',
                'label'       => 'List tags',
                'description' => 'List post tags with their IDs and post counts.',
                'group'       => 'Taxonomy',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $listInput,
                'handler'     => static fn (array $in) => self::list('post_tag', $in),
            ],
            [
                'name'        => 'create_term',
                'label'       => 'Create category or tag',
                'description' => 'Create a category or a tag.',
                'group'       => 'Taxonomy',
                'risk'        => 'write',
                'cap'         => 'manage_categories',
                'input'       => [
                    'taxonomy'    => $taxonomy,
                    'name'        => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'parent'      => ['type' => 'integer', 'description' => 'Parent category ID.'],
                ],
                'required' => ['taxonomy', 'name'],
                'handler'  => [self::class, 'create'],
            ],
            [
                'name'        => 'assign_terms',
                'label'       => 'Assign categories or tags',
                'description' => 'Set the categories or tags of a post. By default the given terms replace the current ones.',
                'group'       => 'Taxonomy',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => [
                    'post_id'  => ['type' => 'integer'],
                    'taxonomy' => $taxonomy,
                    'term_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    'append'   => ['type' => 'boolean', 'default' => false, 'description' => 'Add to the current terms instead of replacing them.'],
                ],
                'required' => ['post_id', 'taxonomy', 'term_ids'],
                'handler'  => [self::class, 'assign'],
            ],
        ];
    }

    private static function list(string $taxonomy, array $in): array
    {
        $terms = get_terms([
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'search'     => $in['search'] ?? '',
            'number'     => min(100, max(1, (int) ($in['per_page'] ?? 50))),
        ]);

        return [
            'items' => array_map(
                static fn ($term) => ['id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'parent' => $term->parent, 'count' => $term->count],
                is_wp_error($terms) ? [] : $terms
            ),
        ];
    }

    public static function create(array $in)
    {
        if (!\in_array($in['taxonomy'] ?? '', self::TAXONOMIES, true)) {
            return new WP_Error('nomimcp_bad_taxonomy', __('Taxonomy must be "category" or "post_tag".', 'nomimcp'));
        }

        $term = wp_insert_term(wp_slash($in['name']), $in['taxonomy'], [
            'description' => wp_slash($in['description'] ?? ''),
            'parent'      => $in['taxonomy'] === 'category' ? (int) ($in['parent'] ?? 0) : 0,
        ]);

        if (is_wp_error($term)) {
            return $term;
        }

        Recorder::snapshot('term', $term['term_id'], 'create', ['taxonomy' => $in['taxonomy']]);

        return ['id' => $term['term_id'], 'name' => $in['name'], 'taxonomy' => $in['taxonomy'], '_summary' => sprintf('Created %s "%s"', $in['taxonomy'], $in['name'])];
    }

    public static function assign(array $in)
    {
        if (!\in_array($in['taxonomy'] ?? '', self::TAXONOMIES, true)) {
            return new WP_Error('nomimcp_bad_taxonomy', __('Taxonomy must be "category" or "post_tag".', 'nomimcp'));
        }

        $post = PostTools::find('post', $in['post_id'] ?? 0);

        if (is_wp_error($post)) {
            return $post;
        }

        Recorder::snapshotTerms($post->ID, $in['taxonomy']);
        $result = wp_set_object_terms($post->ID, array_map('intval', (array) $in['term_ids']), $in['taxonomy'], !empty($in['append']));

        if (is_wp_error($result)) {
            return $result;
        }

        return ['post_id' => $post->ID, 'taxonomy' => $in['taxonomy'], 'term_ids' => wp_get_object_terms($post->ID, $in['taxonomy'], ['fields' => 'ids']), '_summary' => sprintf('Changed %s of "%s"', $in['taxonomy'], $post->post_title)];
    }
}
