<?php

namespace NomiMCP\Seo;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * SEO fields of posts, pages and terms, for the active SEO plugin.
 */
final class SeoTools
{
    private const FIELD_SCHEMA = [
        'title'              => ['type' => 'string', 'description' => 'SEO title, ideally under 60 characters.'],
        'description'        => ['type' => 'string', 'description' => 'Meta description, ideally 120 to 155 characters.'],
        'focus_keyword'      => ['type' => 'string'],
        'canonical'          => ['type' => 'string', 'description' => 'Canonical URL. Empty string removes it.'],
        'noindex'            => ['type' => 'boolean', 'description' => 'true hides the page from search engines.'],
        'nofollow'           => ['type' => 'boolean', 'description' => 'true asks search engines not to follow its links. Not for Yoast SEO terms.'],
        'social_title'       => ['type' => 'string', 'description' => 'Title when shared on social media (Open Graph; X uses it too unless set apart). Empty string removes it.'],
        'social_description' => ['type' => 'string', 'description' => 'Description when shared on social media.'],
        'social_image'       => ['type' => 'string', 'description' => 'Image when shared: an image URL, or a media ID such as "123". Empty string removes it; about 1200 × 630 pixels works best.'],
    ];

    public static function tools(): array
    {
        $id   = ['post_id' => ['type' => 'integer', 'description' => 'ID of the post, page or other content.']];
        $term = ['term_id' => ['type' => 'integer'], 'taxonomy' => ['type' => 'string', 'description' => 'For example category, post_tag or product_cat.']];

        // The setup and settings tools go with these, so they load for the same SEO plugins.
        return array_merge([
            [
                'name'        => 'get_seo_meta',
                'label'       => 'Get SEO meta',
                'description' => 'Read the SEO title, meta description, focus keyword, canonical URL, noindex and nofollow, and the social sharing title, description and image of a post or page.',
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $id,
                'required'    => ['post_id'],
                'handler'     => [self::class, 'get'],
            ],
            [
                'name'        => 'set_seo_meta',
                'label'       => 'Set SEO meta',
                'description' => 'Set SEO fields of a post or page. Only the fields you send change.',
                'group'       => 'SEO',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $id + self::FIELD_SCHEMA,
                'required'    => ['post_id'],
                'handler'     => [self::class, 'set'],
            ],
            [
                'name'        => 'bulk_set_seo_meta',
                'label'       => 'Set SEO meta in bulk',
                'description' => 'Set SEO fields of up to 50 posts or pages in one call, for example after an audit. One undo reverts the whole batch.',
                'group'       => 'SEO',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => ['items' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'object', 'properties' => $id + self::FIELD_SCHEMA, 'required' => ['post_id']]]],
                'required'    => ['items'],
                'handler'     => [self::class, 'bulk'],
            ],
            [
                'name'        => 'get_term_seo_meta',
                'label'       => 'Get term SEO meta',
                'description' => 'Read the SEO fields of a category, tag or other term. With All in One SEO this needs its Pro edition, and terms have no focus keyword.',
                'group'       => 'SEO',
                'risk'        => 'read',
                'cap'         => 'manage_categories',
                'input'       => $term,
                'required'    => ['term_id', 'taxonomy'],
                'handler'     => [self::class, 'getTerm'],
            ],
            [
                'name'        => 'set_term_seo_meta',
                'label'       => 'Set term SEO meta',
                'description' => 'Set SEO fields of a category, tag or other term. Only the fields you send change.',
                'group'       => 'SEO',
                'risk'        => 'write',
                'cap'         => 'manage_categories',
                'input'       => $term + self::FIELD_SCHEMA,
                'required'    => ['term_id', 'taxonomy'],
                'handler'     => [self::class, 'setTerm'],
            ],
        ], SetupTools::tools());
    }

    public static function get(array $in)
    {
        $post = self::post($in);

        return is_wp_error($post) ? $post : ['post_id' => $post->ID, 'seo_plugin' => Providers::label(Providers::active())] + Providers::getPost($post->ID);
    }

    public static function set(array $in)
    {
        $post = self::post($in);

        if (is_wp_error($post)) {
            return $post;
        }

        $changes = array_intersect_key($in, array_flip(Providers::FIELDS));

        if (!$changes) {
            return new WP_Error('nomimcp_missing', __('Send at least one of: title, description, focus_keyword, canonical, noindex, nofollow, social_title, social_description, social_image.', 'nomimcp'));
        }

        Providers::setPost($post->ID, $changes);

        return self::get($in) + ['_summary' => sprintf('Changed SEO %s of "%s"', implode(', ', array_keys($changes)), $post->post_title)];
    }

    public static function bulk(array $in)
    {
        $items = \array_slice((array) ($in['items'] ?? []), 0, 50);
        $posts = [];

        // Check everything first, so a bad item does not leave half a batch applied.
        foreach ($items as $index => $item) {
            $post = self::post((array) $item);

            if (is_wp_error($post)) {
                /* translators: 1: position, 2: reason */
                return new WP_Error('nomimcp_bulk_item', sprintf(__('Item %1$d: %2$s Nothing was changed.', 'nomimcp'), $index + 1, $post->get_error_message()));
            }

            $posts[$index] = $post;
        }

        $done = [];

        foreach ($items as $index => $item) {
            $changes = array_intersect_key((array) $item, array_flip(Providers::FIELDS));

            if ($changes) {
                Providers::setPost($posts[$index]->ID, $changes);
                $done[] = $posts[$index]->ID;
            }
        }

        return ['updated' => $done, '_summary' => sprintf('Changed SEO fields of %d items', \count($done))];
    }

    public static function getTerm(array $in)
    {
        $term = get_term((int) ($in['term_id'] ?? 0), (string) ($in['taxonomy'] ?? ''));

        if (!$term || is_wp_error($term)) {
            return new WP_Error('nomimcp_not_found', __('Term not found.', 'nomimcp'));
        }

        $meta = Providers::getTerm($term->term_id, $term->taxonomy);

        if ($meta === null && Providers::active() === 'aioseo') {
            return new WP_Error('nomimcp_seo_terms', __('Term SEO in All in One SEO needs its Pro edition.', 'nomimcp'));
        }

        if ($meta === null) {
            /* translators: %s: plugin name */
            return new WP_Error('nomimcp_seo_terms', sprintf(__('%s keeps term SEO data in a way this tool cannot read.', 'nomimcp'), Providers::label(Providers::active())));
        }

        return ['term_id' => $term->term_id, 'taxonomy' => $term->taxonomy, 'name' => $term->name] + $meta;
    }

    public static function setTerm(array $in)
    {
        $term = get_term((int) ($in['term_id'] ?? 0), (string) ($in['taxonomy'] ?? ''));

        if (!$term || is_wp_error($term) || !current_user_can('edit_term', $term->term_id)) {
            return new WP_Error('nomimcp_not_found', __('Term not found, or your role may not edit it.', 'nomimcp'));
        }

        $changes = array_intersect_key($in, array_flip(Providers::FIELDS));

        if (!$changes || !Providers::setTerm($term->term_id, $term->taxonomy, $changes)) {
            return new WP_Error('nomimcp_seo_terms', __('Nothing to change, or the active SEO plugin does not support term SEO fields here.', 'nomimcp'));
        }

        return self::getTerm($in) + ['_summary' => sprintf('Changed SEO %s of term "%s"', implode(', ', array_keys($changes)), $term->name)];
    }

    /**
     * @return \WP_Post|WP_Error
     */
    private static function post(array $in)
    {
        $post = get_post((int) ($in['post_id'] ?? 0));

        if (!$post || !current_user_can('edit_post', $post->ID)) {
            return new WP_Error('nomimcp_not_found', __('Post not found, or your role may not edit it.', 'nomimcp'));
        }

        return $post;
    }
}
