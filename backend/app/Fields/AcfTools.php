<?php

namespace NomiMCP\Fields;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Advanced Custom Fields: field groups, field values, and the post types and taxonomies ACF registers, to read.
 *
 * Its public helpers can be used by add-ons.
 */
final class AcfTools
{
    public static function tools(): array
    {
        $object = ['type' => 'string', 'description' => 'Post ID, or "term_12", "user_3", "comment_7", "option" for the default options page, or "option:<post_id>" for an options page that keeps its values under its own post_id.'];

        return [
            self::tool('acf_check_setup', 'Check ACF setup', 'Report the ACF version and edition (free or Pro), what this site can manage (post types and taxonomies need ACF 6.1, options pages ACF Pro 6.2, repeater, flexible content, gallery and clone fields ACF Pro), whether field groups are also saved as Local JSON, and how many field groups, post types, taxonomies and options pages exist. Call it first.', 'read', [], [], 'checkSetup'),
            self::tool('acf_list_field_groups', 'List ACF field groups', 'List ACF field groups with where they appear, how many fields they have, and where each is defined: "db" (made in the ACF screens), "json" (Local JSON) or "php" (registered in code, read only). Pass "post_type" to see only the groups shown on that post type.', 'read', ['post_type' => ['type' => 'string', 'description' => 'Only groups whose location rules match this post type.']], [], 'listGroups'),
            self::tool('acf_get_field_group', 'Get ACF field group', 'Get a field group with every setting, all its fields (sub-fields and flexible content layouts included) and its location rules, in the shape acf_save_field_group takes, plus where it is defined and whether it can be changed here.', 'read', ['key' => ['type' => 'string', 'description' => 'Group key like group_abc123, or its ID.']], ['key'], 'getGroup'),
            self::tool('acf_list_field_types', 'List ACF field types', 'List the field types available, such as text, image, select, repeater.', 'read', [], [], 'fieldTypes'),
            self::tool(
                'acf_get_values',
                'Get ACF values',
                'Read the ACF field values of a post, page, term, user, comment or options page. Without "fields" it returns every field that has a value saved; "include_empty" adds the fields that apply to the object but have none yet. "format": false returns values as stored (IDs instead of image or post arrays).',
                'read',
                [
                    'object'        => $object,
                    'fields'        => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these fields, by name or key.'],
                    'format'        => ['type' => 'boolean', 'default' => true],
                    'include_empty' => ['type' => 'boolean', 'default' => false, 'description' => 'Also list fields that apply to a post, term, user or comment but have no saved value, as null.'],
                ],
                ['object'],
                'getValues'
            ),
            self::tool('acf_list_content_types', 'List ACF post types and taxonomies', 'List the custom post types and taxonomies registered with ACF.', 'read', [], [], 'listTypes'),
            self::tool('acf_get_content_type', 'Get ACF post type or taxonomy', 'Read one post type, taxonomy or options page registered with ACF, with every setting.', 'read', ['key' => ['type' => 'string', 'description' => 'Key from acf_list_content_types or acf_list_options_pages, such as "post_type_65a1…", or the slug or menu slug.']], ['key'], 'getContentType'),
            self::tool('acf_list_options_pages', 'List ACF options pages', 'List ACF options pages: those made in the ACF screens, and those registered in code, with the post_id their values are kept under.', 'read', [], [], 'listOptionsPages'),
        ];
    }

    /**
     * One ACF tool entry. An add-on can build its own entries with it and pass its class for the handler.
     */
    public static function tool(string $name, string $label, string $description, string $risk, array $input, array $required, string $method, string $class = self::class): array
    {
        return ['name' => $name, 'label' => $label, 'description' => $description, 'group' => 'ACF', 'risk' => $risk, 'cap' => $risk === 'admin' ? 'manage_options' : 'edit_posts', 'input' => $input, 'required' => $required, 'handler' => [$class, $method]];
    }

    public static function checkSetup(): array
    {
        $pro     = \defined('ACF_PRO') || class_exists('\acf_pro');
        $version = \defined('ACF_VERSION') ? ACF_VERSION : (\function_exists('acf') && isset(acf()->version) ? (string) acf()->version : '');
        $types   = \function_exists('acf_get_acf_post_types');
        $pages   = \function_exists('acf_import_internal_post_type') && post_type_exists('acf-ui-options-page');
        $issues  = [];

        if (!$types) {
            $issues[] = __('ACF older than 6.1: post types and taxonomies cannot be managed with ACF.', 'nomimcp');
        }

        if (!$pro) {
            $issues[] = __('ACF free: no options pages, and no repeater, flexible content, gallery or clone fields.', 'nomimcp');
        }

        return [
            'version'    => $version,
            'edition'    => $pro ? 'pro' : 'free',
            'can'        => ['post_types_and_taxonomies' => $types, 'options_pages' => $pages, 'pro_fields' => $pro],
            'local_json' => \function_exists('acf_get_setting') && (bool) acf_get_setting('json') && is_dir((string) acf_get_setting('save_json')),
            'counts'     => [
                'field_groups'  => \count((array) acf_get_field_groups()),
                'post_types'    => $types ? \count((array) acf_get_acf_post_types()) : 0,
                'taxonomies'    => $types ? \count((array) acf_get_acf_taxonomies()) : 0,
                'options_pages' => \count(self::listOptionsPages()['options_pages']),
            ],
            'issues'     => $issues,
        ];
    }

    public static function listGroups(array $in = [])
    {
        $postType = sanitize_key((string) ($in['post_type'] ?? ''));
        $groups   = $postType !== '' ? acf_get_field_groups(['post_type' => $postType]) : acf_get_field_groups();

        return ['field_groups' => array_values(
            array_map(
                static fn ($group) => [
                    'key'      => $group['key'],
                    'title'    => $group['title'],
                    'active'   => (bool) $group['active'],
                    'source'   => self::source($group),
                    'fields'   => \count(acf_get_fields($group['key']) ?: []),
                    'location' => $group['location'],
                ],
                (array) $groups
            )
        )
        ];
    }

    public static function getGroup(array $in)
    {
        $group = acf_get_field_group(self::key($in['key'] ?? ''));

        if (!$group) {
            return new WP_Error('nomimcp_not_found', __('Field group not found. Use acf_list_field_groups.', 'nomimcp'));
        }

        $source = self::source($group);

        return self::export($group) + ['source' => $source, 'editable' => $source !== 'php'];
    }

    public static function fieldTypes(): array
    {
        return ['field_types' => array_values(array_map(static fn ($type) => ['type' => $type['name'], 'label' => $type['label'], 'category' => $type['category']], acf_get_field_types_info()))];
    }

    public static function getValues(array $in)
    {
        $object = self::object((string) ($in['object'] ?? ''), false);

        if (is_wp_error($object)) {
            return $object;
        }

        $format = !isset($in['format']) || (bool) $in['format'];

        if (!empty($in['fields'])) {
            $values  = [];
            $unknown = [];

            foreach ((array) $in['fields'] as $selector) {
                $field = self::field((string) $selector, $object);

                if ($field) {
                    $values[$field['name']] = get_field($field['key'], $object, $format);
                } else {
                    $unknown[] = (string) $selector;
                }
            }

            return ['object' => $object, 'values' => (object) $values, 'unknown_fields' => $unknown];
        }

        $values = (array) (get_fields($object, $format) ?: []);

        if (!empty($in['include_empty'])) {
            foreach (self::applicable($object) as $field) {
                if (!\array_key_exists($field['name'], $values)) {
                    $values[$field['name']] = null;
                }
            }
        }

        return ['object' => $object, 'values' => (object) $values];
    }

    public static function listTypes()
    {
        if (!\function_exists('acf_get_acf_post_types')) {
            return new WP_Error('nomimcp_acf_version', __('This needs ACF 6.1 or newer.', 'nomimcp'));
        }

        return [
            'post_types' => array_map(static fn ($type) => ['key' => $type['key'], 'post_type' => $type['post_type'], 'title' => $type['title'], 'active' => (bool) $type['active']], acf_get_acf_post_types()),
            'taxonomies' => array_map(static fn ($tax) => ['key' => $tax['key'], 'taxonomy' => $tax['taxonomy'], 'title' => $tax['title'], 'object_type' => $tax['object_type'] ?? [], 'active' => (bool) $tax['active']], acf_get_acf_taxonomies()),
        ];
    }

    /**
     * Read a post type, taxonomy or options page that ACF registers.
     */
    public static function getContentType(array $in)
    {
        foreach (['acf-post-type', 'acf-taxonomy', 'acf-ui-options-page'] as $kind) {
            $item = self::internal((string) ($in['key'] ?? ''), $kind);

            if ($item) {
                return ['kind' => ['acf-post-type' => 'post type', 'acf-taxonomy' => 'taxonomy', 'acf-ui-options-page' => 'options page'][$kind]] + acf_prepare_internal_post_type_for_export($item, $kind);
            }
        }

        return new WP_Error('nomimcp_not_found', __('Nothing with this key or slug. Use acf_list_content_types or acf_list_options_pages.', 'nomimcp'));
    }

    public static function listOptionsPages(): array
    {
        $out = [];

        if (\function_exists('acf_get_internal_post_type_posts')) {
            foreach ((array) acf_get_internal_post_type_posts('acf-ui-options-page') as $page) {
                $out[] = ['key' => (string) $page['key'], 'menu_slug' => (string) ($page['menu_slug'] ?? ''), 'page_title' => (string) ($page['page_title'] ?? $page['title'] ?? ''), 'parent_slug' => (string) ($page['parent_slug'] ?? ''), 'post_id' => (string) ($page['post_id'] ?? 'options'), 'active' => !empty($page['active']), 'editable' => true];
            }
        }

        foreach (\function_exists('acf_get_options_pages') ? (array) acf_get_options_pages() : [] as $slug => $page) {
            if (!\in_array($slug, array_column($out, 'menu_slug'), true)) {
                $out[] = ['menu_slug' => (string) $slug, 'page_title' => (string) ($page['page_title'] ?? ''), 'parent_slug' => (string) ($page['parent_slug'] ?? ''), 'post_id' => (string) ($page['post_id'] ?? 'options'), 'editable' => false];
            }
        }

        return ['options_pages' => $out, 'note' => 'Values on an options page are read and set with acf_get_values and acf_update_values: the object "option" for post_id "options", or "option:<post_id>" for a page with its own post_id.'];
    }

    /**
     * The group with every setting and field, in the shape acf_import_field_group() takes, without the row ID.
     */
    public static function export(array $group): array
    {
        $group['fields'] = acf_get_fields($group['key']) ?: [];
        $export          = acf_prepare_field_group_for_export($group);

        unset($export['ID'], $export['local'], $export['local_file'], $export['modified'], $export['_valid']);

        return $export + ['fields' => []];
    }

    /**
     * Where a field group is defined: "php" (code), "json" (Local JSON) or "db".
     */
    public static function source(array $group): string
    {
        $local = (string) ($group['local'] ?? '');

        return \in_array($local, ['php', 'json'], true) ? $local : 'db';
    }

    /**
     * Find a field by name or key, preferring the one that belongs to the object.
     */
    public static function field(string $selector, string $object): ?array
    {
        if ($selector === '') {
            return null;
        }

        $field = \function_exists('acf_maybe_get_field') ? acf_maybe_get_field($selector, $object, false) : null;
        $field = $field ?: acf_get_field($selector);

        return \is_array($field) && !empty($field['key']) ? $field : null;
    }

    /**
     * Every field whose group's location rules match a post, term, user or comment.
     */
    private static function applicable(string $object): array
    {
        $screen = null;

        if (ctype_digit($object)) {
            $screen = ['post_id' => (int) $object, 'post_type' => get_post_type((int) $object)];
        } elseif (preg_match('/^(term|user|comment)_(\d+)$/', $object, $m)) {
            $term    = $m[1] === 'term' ? get_term((int) $m[2]) : null;
            $comment = $m[1] === 'comment' ? get_comment((int) $m[2]) : null;
            $screen  = ['term' => $term instanceof \WP_Term ? ['taxonomy' => $term->taxonomy] : null, 'user' => ['user_id' => (int) $m[2], 'user_form' => 'edit'], 'comment' => $comment ? ['comment' => get_post_type((int) $comment->comment_post_ID)] : null][$m[1]];
        }

        $out = [];

        foreach ($screen ? (array) acf_get_field_groups($screen) : [] as $group) {
            $out = array_merge($out, (array) (acf_get_fields($group['key']) ?: []));
        }

        return $out;
    }

    /**
     * Find a post type, taxonomy or options page made in the ACF screens by its key, ID or slug.
     */
    public static function internal(string $keyOrSlug, string $kind): ?array
    {
        if ($keyOrSlug === '' || !\function_exists('acf_get_internal_post_type')) {
            return null;
        }

        $item = acf_get_internal_post_type(self::key($keyOrSlug), $kind);

        if ($item) {
            return $item;
        }

        $slugField = ['acf-post-type' => 'post_type', 'acf-taxonomy' => 'taxonomy', 'acf-ui-options-page' => 'menu_slug'][$kind];

        foreach (\function_exists('acf_get_internal_post_type_posts') ? (array) acf_get_internal_post_type_posts($kind) : [] as $candidate) {
            if (($candidate[$slugField] ?? '') === $keyOrSlug) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return string|WP_Error ACF's ID for the object: a post ID, term_ID, user_ID, comment_ID, "option" or an options page's post_id.
     */
    public static function object(string $object, bool $forWrite)
    {
        if (ctype_digit($object)) {
            return current_user_can('edit_post', (int) $object) ? $object : new WP_Error('nomimcp_not_found', __('Post not found, or your role may not edit it.', 'nomimcp'));
        }

        if (preg_match('/^(term|user|comment)_(\d+)$/', $object, $m)) {
            $allowed = ['term' => 'edit_term', 'user' => 'edit_user', 'comment' => 'edit_comment'][$m[1]];

            return current_user_can($allowed, (int) $m[2]) ? $object : new WP_Error('nomimcp_cap', __('Not found, or your role may not edit it.', 'nomimcp'));
        }

        if ($object === 'option' || $object === 'options' || preg_match('/^options?:([A-Za-z0-9_-]+)$/', $object, $m)) {
            $postId = isset($m[1]) ? $m[1] : 'option';

            if (is_numeric($postId) || preg_match('/^(term|user|comment|post|block|widget)_/', $postId)) {
                return new WP_Error('nomimcp_missing', __('An options page post_id is a name such as "options" or "theme_settings".', 'nomimcp'));
            }

            return current_user_can('manage_options') ? $postId : new WP_Error('nomimcp_cap', __('Options pages need an administrator.', 'nomimcp'));
        }

        return new WP_Error('nomimcp_missing', __('Give a post ID, "term_ID", "user_ID", "comment_ID", "option" or "option:<post_id>".', 'nomimcp'));
    }

    /**
     * A group, post type or taxonomy key as ACF takes it: the row ID as a number, anything else as a string.
     */
    public static function key($key)
    {
        return ctype_digit((string) $key) ? (int) $key : (string) $key;
    }
}
