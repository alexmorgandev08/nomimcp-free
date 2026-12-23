<?php

namespace NomiMCP\Fields;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Meta Box, to read: setup and extensions, post types and taxonomies (MB Custom Post Types), field types,
 * field groups, settings pages (MB Settings Page), relationships and their connections (MB Relationships),
 * and field values on posts, terms, users, comments and settings pages.
 *
 * Each definition made in the admin is a post of its own type: "mb-post-type", "mb-taxonomy",
 * "meta-box", "mb-settings-page", "mb-relationship". Nothing here changes them. Its public helpers can be
 * used by add-ons.
 */
final class MetaBoxTools
{
    public const TYPES = ['post_type' => 'mb-post-type', 'taxonomy' => 'mb-taxonomy', 'field_group' => 'meta-box', 'settings_page' => 'mb-settings-page', 'relationship' => 'mb-relationship'];

    private const FIELD_TYPES = ['text', 'textarea', 'wysiwyg', 'number', 'range', 'email', 'url', 'tel', 'password', 'select', 'select_advanced', 'radio', 'checkbox', 'checkbox_list', 'switch', 'button_group', 'image_select', 'date', 'datetime', 'time', 'color', 'single_image', 'image_advanced', 'image', 'file', 'file_advanced', 'video', 'oembed', 'map', 'osm', 'post', 'taxonomy', 'taxonomy_advanced', 'user', 'group', 'slider', 'fieldset_text', 'key_value', 'text_list', 'heading', 'divider', 'custom_html', 'icon', 'background', 'sidebar', 'autocomplete', 'hidden', 'week', 'month', 'button', 'file_upload', 'image_upload'];

    /**
 * Settings every field takes, and the extra ones of each type, for metabox_get_field_type.
*/
    private const COMMON_SETTINGS = ['id' => 'Field id, the meta key.', 'name' => 'Label.', 'type' => 'Field type.', 'desc' => 'Help text under the field.', 'label_description' => 'Help text under the label.', 'std' => 'Default value.', 'placeholder' => 'Placeholder text.', 'required' => 'true to require a value.', 'disabled' => 'true to show it greyed out.', 'readonly' => 'true to show it without editing.', 'clone' => 'true to let it repeat.', 'sort_clone' => 'true to let repeats be dragged.', 'max_clone' => 'Most repeats.', 'add_button' => 'Text of the add button for repeats.', 'columns' => 'Width, 1 to 12.', 'class' => 'CSS class.', 'tooltip' => 'Tooltip text.', 'attributes' => 'HTML attributes, such as {"maxlength": 80}.', 'save_field' => 'false to show it without saving.'];

    private const TYPE_SETTINGS = [
        'text'              => ['size' => 'Input width.', 'prepend' => 'Text before the input.', 'append' => 'Text after the input.', 'datalist' => '{"options": [ … ]} suggestions.'],
        'textarea'          => ['rows' => 'Rows.', 'cols' => 'Columns.'],
        'wysiwyg'           => ['raw' => 'true to save without autop.', 'options' => 'wp_editor() arguments, such as {"textarea_rows": 8, "media_buttons": false}.'],
        'number'            => ['min' => 'Lowest value.', 'max' => 'Highest value.', 'step' => 'Step, or "any".'],
        'range'             => ['min' => 'Lowest value.', 'max' => 'Highest value.', 'step' => 'Step.'],
        'slider'            => ['prefix' => 'Text before the value.', 'suffix' => 'Text after the value.', 'js_options' => 'jQuery UI slider options, such as {"min": 0, "max": 100}.'],
        'select'            => ['options' => 'value => label.', 'multiple' => 'true for several values.', 'select_all_none' => 'true to show select all/none.'],
        'select_advanced'   => ['options' => 'value => label.', 'multiple' => 'true for several values.', 'js_options' => 'Select2 options.'],
        'radio'             => ['options' => 'value => label.', 'inline' => 'true to show choices on one line.'],
        'checkbox_list'     => ['options' => 'value => label.', 'inline' => 'true to show choices on one line.', 'select_all_none' => 'true to show select all/none.'],
        'button_group'      => ['options' => 'value => label.', 'multiple' => 'true for several values.', 'inline' => 'true for one line.'],
        'image_select'      => ['options' => 'value => image URL.', 'multiple' => 'true for several values.'],
        'autocomplete'      => ['options' => 'value => label, or an AJAX URL.'],
        'checkbox'          => [],
        'switch'            => ['style' => 'rounded or square.', 'on_label' => 'Text when on.', 'off_label' => 'Text when off.'],
        'date'              => ['js_options' => 'jQuery UI datepicker options, such as {"dateFormat": "yy-mm-dd"}.', 'timestamp' => 'true to save a Unix timestamp.', 'save_format' => 'PHP date format to save in.', 'inline' => 'true to show the calendar open.'],
        'datetime'          => ['js_options' => 'Datepicker and timepicker options.', 'timestamp' => 'true to save a Unix timestamp.', 'save_format' => 'PHP date format to save in.', 'inline' => 'true to show the calendar open.'],
        'time'              => ['js_options' => 'Timepicker options, such as {"timeFormat": "HH:mm"}.', 'inline' => 'true to show it open.'],
        'color'             => ['alpha_channel' => 'true to allow transparency.', 'js_options' => 'Iris colour picker options, such as {"palettes": ["#fff", "#000"]}.'],
        'single_image'      => ['image_size' => 'Preview size, such as thumbnail.', 'force_delete' => 'true to delete the file when it is removed.'],
        'image_advanced'    => ['max_file_uploads' => 'Most images.', 'max_status' => 'true to show "x of y".', 'image_size' => 'Preview size.', 'force_delete' => 'true to delete files when removed.'],
        'image'             => ['max_file_uploads' => 'Most images.', 'force_delete' => 'true to delete files when removed.'],
        'file'              => ['max_file_uploads' => 'Most files.', 'force_delete' => 'true to delete files when removed.', 'upload_dir' => 'Folder to upload into.'],
        'file_advanced'     => ['max_file_uploads' => 'Most files.', 'mime_type' => 'Allowed types, such as "application/pdf".', 'max_status' => 'true to show "x of y".', 'force_delete' => 'true to delete files when removed.'],
        'video'             => ['max_file_uploads' => 'Most videos.', 'force_delete' => 'true to delete files when removed.'],
        'oembed'            => ['size' => 'Input width.', 'not_available_string' => 'Text when the URL has no embed.'],
        'map'               => ['api_key' => 'Google Maps API key (required).', 'address_field' => 'Id of the text field holding the address.', 'std' => '"latitude,longitude,zoom".', 'language' => 'Map language.', 'region' => 'Region code.'],
        'osm'               => ['address_field' => 'Id of the text field holding the address.', 'std' => '"latitude,longitude,zoom".', 'language' => 'Map language.', 'region' => 'Region code.'],
        'post'              => ['post_type' => 'Post type or list of them.', 'field_type' => 'select, select_advanced, select_tree, checkbox_list, checkbox_tree or radio_list.', 'multiple' => 'true for several posts.', 'query_args' => 'WP_Query arguments.', 'add_new' => 'true to allow adding a post from the field.'],
        'taxonomy'          => ['taxonomy' => 'Taxonomy or list of them.', 'field_type' => 'select, select_advanced, select_tree, checkbox_list, checkbox_tree or radio_list.', 'remove_default' => 'true to hide the default taxonomy box.', 'query_args' => 'get_terms() arguments.', 'add_new' => 'true to allow adding a term.'],
        'taxonomy_advanced' => ['taxonomy' => 'Taxonomy or list of them.', 'field_type' => 'select, select_advanced, select_tree, checkbox_list or checkbox_tree.', 'multiple' => 'true for several terms.', 'query_args' => 'get_terms() arguments.'],
        'user'              => ['field_type' => 'select, select_advanced, checkbox_list or radio_list.', 'multiple' => 'true for several users.', 'query_args' => 'get_users() arguments.', 'display_field' => 'User field to show, such as display_name.'],
        'group'             => ['fields' => 'Sub-fields, each a field of its own.', 'collapsible' => 'true to let it fold.', 'group_title' => 'Title of each repeat, such as "{#}. {name}".', 'default_state' => 'expanded or collapsed.', 'save_state' => 'true to remember folding.'],
        'fieldset_text'     => ['options' => 'key => label of each input.'],
        'text_list'         => ['options' => 'placeholder => label of each input.'],
        'key_value'         => ['placeholder' => '{"key": "…", "value": "…"}.'],
        'heading'           => ['desc' => 'Text under the heading.'],
        'divider'           => [],
        'custom_html'       => ['std' => 'The HTML to show.'],
        'icon'              => ['icon_set' => 'Icon set, such as font-awesome-free or dashicons.', 'icon_file' => 'URL or path of a custom icon list.'],
        'background'        => [],
        'sidebar'           => ['field_type' => 'select, select_advanced, checkbox_list or radio_list.'],
        'hidden'            => ['std' => 'The value it keeps.'],
        'week'              => ['js_options' => 'Picker options.'],
        'month'             => ['js_options' => 'Picker options.'],
        'button'            => ['std' => 'Button text.', 'attributes' => 'HTML attributes, such as {"data-action": "…"}.'],
        'file_upload'       => ['max_file_uploads' => 'Most files.', 'max_file_size' => 'Largest file, such as "2mb".', 'mime_type' => 'Allowed types.', 'force_delete' => 'true to delete files when removed.'],
        'image_upload'      => ['max_file_uploads' => 'Most images.', 'max_file_size' => 'Largest file, such as "2mb".', 'image_size' => 'Preview size.', 'force_delete' => 'true to delete files when removed.'],
    ];

    public static function tools(): array
    {
        $slug = ['slug' => ['type' => 'string']];

        return [
            self::tool('metabox_check_setup', 'Check Meta Box setup', 'Report the Meta Box version and which extensions are active (Builder, Custom Post Types, Settings Page, Relationships, Group, Term Meta, User Meta, Custom Table), with the tools each one unlocks, and how many field groups come from the builder and from code. Call it first.', 'read', [], [], 'checkSetup', 'edit_posts'),
            self::tool('metabox_list_post_types', 'List Meta Box post types', 'List the post types made with MB Custom Post Types.', 'read', [], [], 'listPostTypes'),
            self::tool('metabox_get_post_type', 'Get Meta Box post type', 'Read one post type with every setting.', 'read', $slug, ['slug'], 'getPostType'),
            self::tool('metabox_list_taxonomies', 'List Meta Box taxonomies', 'List the taxonomies made with MB Custom Post Types.', 'read', [], [], 'listTaxonomies'),
            self::tool('metabox_get_taxonomy', 'Get Meta Box taxonomy', 'Read one taxonomy with every setting.', 'read', $slug, ['slug'], 'getTaxonomy'),

            self::tool('metabox_list_field_types', 'List Meta Box field types', 'List the kinds of field Meta Box has.', 'read', [], [], 'fieldTypes'),
            self::tool('metabox_get_field_type', 'Get Meta Box field type settings', 'List the settings a field of one type takes, with what each does: the settings every field has, and the type\'s own, such as "options" for select or "post_type" and "field_type" for post.', 'read', ['type' => ['type' => 'string', 'enum' => self::FIELD_TYPES]], ['type'], 'fieldType', 'edit_posts'),
            self::tool('metabox_list_field_groups', 'List Meta Box field groups', 'List every field group on the site, from the builder or from code, with where it shows. Pass "post_type" to list only the groups shown on that post type.', 'read', ['post_type' => ['type' => 'string']], [], 'listGroups', 'edit_posts'),
            self::tool('metabox_get_field_group', 'Get Meta Box field group', 'Read one field group: where it shows, its place on the edit screen and its fields.', 'read', ['id' => ['type' => 'string']], ['id'], 'getGroup', 'edit_posts'),

            self::tool('metabox_list_settings_pages', 'List Meta Box settings pages', 'List the settings pages made with MB Settings Page.', 'read', [], [], 'listSettingsPages'),
            self::tool('metabox_get_settings_page', 'Get Meta Box settings page', 'Read one settings page with every setting, where its values are kept (option_name), and the field groups shown on it.', 'read', ['id' => ['type' => 'string']], ['id'], 'getSettingsPage'),

            self::tool('metabox_list_relationships', 'List Meta Box relationships', 'List the relationships registered with MB Relationships, such as events to speakers.', 'read', [], [], 'listRelationships', 'edit_posts'),
            self::tool('metabox_get_relationship', 'Get Meta Box relationship', 'Read one relationship with every setting of both sides, whether it can be changed here, and how many connections it has. "include_connections" adds the first 25 connected pairs.', 'read', ['id' => ['type' => 'string'], 'include_connections' => ['type' => 'boolean', 'default' => false]], ['id'], 'getRelationship', 'edit_posts'),
            self::tool('metabox_list_connected', 'List connected objects', 'List what one object is connected to in a relationship, a page at a time.', 'read', ['relationship' => ['type' => 'string'], 'object_id' => ['type' => 'integer'], 'direction' => ['type' => 'string', 'enum' => ['from', 'to'], 'default' => 'from', 'description' => '"from" lists what it points to; "to" lists what points to it.'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50], 'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0]], ['relationship', 'object_id'], 'listConnected', 'edit_posts'),

            self::tool('metabox_get_values', 'Get Meta Box values', 'Read field values on a post, term, user, comment or settings page: every field that applies, only the "fields" named, or only those of one field "group".', 'read', self::target(), ['object'], 'getValues', 'edit_posts'),
        ];
    }

    private static function tool(string $name, string $label, string $description, string $risk, array $input, array $required, string $method, string $cap = 'manage_options'): array
    {
        return ['name' => $name, 'label' => $label, 'description' => $description, 'group' => 'Meta Box', 'risk' => $risk, 'cap' => $cap, 'input' => $input, 'required' => $required, 'handler' => [self::class, $method]];
    }

    public static function target(): array
    {
        return ['object' => ['type' => 'string', 'description' => '"post:12", "term:5", "user:3", "comment:9" or "setting:<option name>".'], 'fields' => ['type' => 'array', 'items' => ['type' => 'string']], 'group' => ['type' => 'string', 'description' => 'Id of a field group: only its fields.']];
    }

    // Post types and taxonomies.

    public static function listPostTypes()
    {
        return self::ready('post_type') ?: ['post_types' => array_map(static fn ($post) => self::summary($post), self::posts('post_type'))];
    }

    public static function getPostType(array $in)
    {
        return self::ready('post_type') ?: self::getDefinition('post_type', (string) ($in['slug'] ?? ''));
    }

    public static function listTaxonomies()
    {
        return self::ready('taxonomy') ?: ['taxonomies' => array_map(static fn ($post) => self::summary($post), self::posts('taxonomy'))];
    }

    public static function getTaxonomy(array $in)
    {
        return self::ready('taxonomy') ?: self::getDefinition('taxonomy', (string) ($in['slug'] ?? ''));
    }

    public static function getDefinition(string $kind, string $slug)
    {
        $post = self::find($kind, $slug);

        return $post ? self::summary($post) + ['settings' => (object) self::decode($post)] : self::missing($kind);
    }

    // Setup.

    public static function checkSetup(): array
    {
        $extensions = [
            'builder'           => post_type_exists(self::TYPES['field_group']),
            'custom_post_types' => post_type_exists(self::TYPES['post_type']) && post_type_exists(self::TYPES['taxonomy']),
            'settings_page'     => class_exists('\MBSP\Loader') || \function_exists('mb_settings_page') || post_type_exists(self::TYPES['settings_page']),
            'relationships'     => class_exists('\MB_Relationships_API'),
            'group'             => class_exists('\RWMB_Group_Field'),
            'term_meta'         => class_exists('\MBTM\Loader') || class_exists('\RWMB_Term_Storage'),
            'user_meta'         => class_exists('\MBUM\Loader') || class_exists('\MB_User_Meta_Box'),
            'comment_meta'      => class_exists('\MB_Comment_Meta_Box') || class_exists('\MB_Comment_Meta_Loader'),
            'custom_table'      => class_exists('\MetaBox\CustomTable\Loader') || class_exists('\MBCT\Loader') || \function_exists('mb_custom_table_load'),
        ];

        $unlocks = [
            'builder'           => 'metabox_save_field_group, metabox_delete_field_group',
            'custom_post_types' => 'metabox_save_post_type, metabox_save_taxonomy and their list/get/delete tools',
            'settings_page'     => 'metabox_*_settings_page, and "setting:<option>" in metabox_get_values / metabox_update_values',
            'relationships'     => 'metabox_list_relationships, metabox_connect, metabox_list_connected (metabox_save_relationship also needs the builder)',
            'group'             => 'fields of type "group"',
            'term_meta'         => 'field groups on terms, and "term:<id>" values',
            'user_meta'         => 'field groups on users, and "user:<id>" values',
            'comment_meta'      => 'field groups on comments, and "comment:<id>" values',
            'custom_table'      => 'field groups that keep values in their own table',
        ];

        $builder = 0;
        $code    = 0;

        foreach (array_keys(self::registered()) as $id) {
            self::find('field_group', (string) $id) ? ++$builder : ++$code;
        }

        $missing = array_keys(array_filter($extensions, static fn ($on) => !$on));

        return [
            'version'      => \defined('RWMB_VER') ? RWMB_VER : '',
            'extensions'   => $extensions,
            'unlocks'      => array_intersect_key($unlocks, array_filter($extensions)),
            'field_groups' => ['builder' => $builder, 'code' => $code],
            'issues'       => $missing ? [sprintf(/* translators: %s: extension list */ __('Not active: %s. Tools that need them return an error.', 'nomimcp'), implode(', ', $missing))] : [],
        ];
    }

    // Field groups.

    public static function fieldTypes(): array
    {
        return ['field_types' => self::FIELD_TYPES, 'note' => 'Choice fields take "options" as value => label. "group" holds sub-fields in "fields". Any field can repeat with "clone": true. Some types need an extension (group needs MB Group).'];
    }

    public static function fieldType(array $in)
    {
        $type = (string) ($in['type'] ?? '');

        if (!isset(self::TYPE_SETTINGS[$type])) {
            return new WP_Error('nomimcp_not_found', __('Unknown field type. Use metabox_list_field_types.', 'nomimcp'));
        }

        return ['type' => $type, 'settings' => (object) self::TYPE_SETTINGS[$type], 'common' => self::COMMON_SETTINGS, 'note' => 'Put these on the field object in metabox_save_field_group. Extensions such as MB Conditional Logic add more ("visible", "hidden").'];
    }

    public static function listGroups(array $in = []): array
    {
        $out      = [];
        $postType = sanitize_key((string) ($in['post_type'] ?? ''));

        foreach (self::registered() as $id => $box) {
            if ($postType !== '' && !self::onPostType($box, $postType)) {
                continue;
            }

            $editable = self::find('field_group', (string) $id) !== null;
            $out[]    = ['id' => (string) $id, 'title' => (string) ($box['title'] ?? $id), 'shows_on' => self::where($box), 'fields' => \count((array) ($box['fields'] ?? [])), 'source' => $editable ? 'builder' : 'code', 'editable' => $editable];
        }

        return ['field_groups' => $out];
    }

    /**
     * Whether a field group shows on the edit screen of a post type.
     */
    private static function onPostType(array $box, string $postType): bool
    {
        return (empty($box['type']) || $box['type'] === 'post') && empty($box['taxonomies']) && empty($box['settings_pages']) && \in_array($postType, (array) ($box['post_types'] ?? ['post']), true);
    }

    public static function getGroup(array $in)
    {
        $id   = (string) ($in['id'] ?? '');
        $post = self::find('field_group', $id);
        $box  = $post ? (array) get_post_meta($post->ID, 'meta_box', true) : (self::registered()[$id] ?? null);

        if (!$box) {
            return self::missing('field_group');
        }

        return ['id' => $id, 'title' => (string) ($box['title'] ?? ($post->post_title ?? $id)), 'shows_on' => self::where($box), 'context' => $box['context'] ?? 'normal', 'priority' => $box['priority'] ?? 'high', 'fields' => array_values((array) ($box['fields'] ?? [])), 'editable' => (bool) $post, 'note' => $post ? '' : 'This group is registered in code, so it is changed in code.'];
    }

    // Settings pages.

    public static function listSettingsPages()
    {
        if (!post_type_exists(self::TYPES['settings_page'])) {
            return new WP_Error('nomimcp_mb_ext', __('MB Settings Page is not active.', 'nomimcp'));
        }

        return ['settings_pages' => array_map(
            static function ($post) {
                $page = (array) get_post_meta($post->ID, 'settings_page', true);

                return ['id' => $post->post_name, 'menu_title' => (string) ($page['menu_title'] ?? $post->post_title), 'option_name' => (string) ($page['option_name'] ?? $post->post_name), 'parent' => (string) ($page['parent'] ?? ''), 'edit_link' => admin_url((empty($page['parent']) ? 'admin.php' : $page['parent']) . (strpos((string) ($page['parent'] ?? ''), '?') !== false ? '&' : '?') . 'page=' . $post->post_name)];
            },
            self::posts('settings_page')
        )
        ];
    }

    public static function getSettingsPage(array $in)
    {
        $id   = (string) ($in['id'] ?? '');
        $post = post_type_exists(self::TYPES['settings_page']) ? self::find('settings_page', $id) : null;
        $page = $post ? (array) get_post_meta($post->ID, 'settings_page', true) : null;

        // Settings pages registered in code are read only.
        if ($page === null) {
            foreach ((array) apply_filters('mb_settings_pages', []) as $candidate) {
                if (\is_array($candidate) && ($candidate['id'] ?? '') === $id) {
                    $page = $candidate;
                }
            }
        }

        if ($page === null) {
            return new WP_Error('nomimcp_not_found', __('No settings page with this id. Use metabox_list_settings_pages.', 'nomimcp'));
        }

        $option = (string) ($page['option_name'] ?? $id);
        $groups = [];

        foreach (self::registered() as $boxId => $box) {
            if (\in_array($id, (array) ($box['settings_pages'] ?? []), true)) {
                $groups[] = ['id' => (string) $boxId, 'title' => (string) ($box['title'] ?? $boxId), 'fields' => \count((array) ($box['fields'] ?? []))];
            }
        }

        return ['id' => $id, 'option_name' => $option, 'editable' => $post !== null, 'settings' => (object) $page, 'field_groups' => $groups, 'values_object' => 'setting:' . $option];
    }

    // Relationships.

    public static function listRelationships()
    {
        if (!class_exists('\MB_Relationships_API')) {
            return new WP_Error('nomimcp_mb_ext', __('MB Relationships is not active.', 'nomimcp'));
        }

        $out = [];

        foreach ((array) \MB_Relationships_API::get_all_relationships_settings() as $id => $settings) {
            $settings = (array) $settings;
            $side     = static fn ($s) => array_filter(['object_type' => $s['object_type'] ?? 'post', 'post_type' => $s['post_type'] ?? null, 'taxonomy' => $s['taxonomy'] ?? null, 'title' => $s['meta_box']['title'] ?? null]);
            $out[]    = ['id' => (string) $id, 'from' => $side((array) ($settings['from'] ?? [])), 'to' => $side((array) ($settings['to'] ?? [])), 'reciprocal' => !empty($settings['reciprocal']), 'editable' => self::find('relationship', (string) $id) !== null];
        }

        return ['relationships' => $out];
    }

    public static function getRelationship(array $in)
    {
        global $wpdb;

        if (!class_exists('\MB_Relationships_API')) {
            return new WP_Error('nomimcp_mb_ext', __('MB Relationships is not active.', 'nomimcp'));
        }

        $id       = (string) ($in['id'] ?? '');
        $settings = ((array) \MB_Relationships_API::get_all_relationships_settings())[$id] ?? null;

        if ($settings === null) {
            return new WP_Error('nomimcp_not_found', __('No relationship with this id. Use metabox_list_relationships.', 'nomimcp'));
        }

        $table       = $wpdb->prefix . 'mb_relationships';
        $connections = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE type = %s', $table, $id)) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        $out = ['id' => $id, 'settings' => json_decode((string) wp_json_encode($settings), true), 'editable' => self::find('relationship', $id) !== null, 'connections' => $connections];

        if (!empty($in['include_connections']) && $connections) {
            $out['connected_pairs'] = array_map(static fn ($row) => ['from' => (int) $row['from'], 'to' => (int) $row['to']], (array) $wpdb->get_results($wpdb->prepare('SELECT `from`, `to` FROM %i WHERE type = %s ORDER BY ID LIMIT 25', $table, $id), ARRAY_A)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        return $out;
    }

    public static function listConnected(array $in)
    {
        if (!class_exists('\MB_Relationships_API')) {
            return new WP_Error('nomimcp_mb_ext', __('MB Relationships is not active.', 'nomimcp'));
        }

        $relationship = (string) ($in['relationship'] ?? '');
        $id           = (int) ($in['object_id'] ?? 0);

        try {
            $items = (array) \MB_Relationships_API::get_connected(['id' => $relationship, ($in['direction'] ?? 'from') === 'to' ? 'to' : 'from' => $id, 'nopaging' => true]);
        } catch (\Throwable $e) {
            return new WP_Error('nomimcp_mb_rel', $e->getMessage());
        }

        $limit  = min(200, max(1, (int) ($in['limit'] ?? 50)));
        $offset = max(0, (int) ($in['offset'] ?? 0));
        $total  = \count($items);
        $items  = \array_slice(array_values($items), $offset, $limit);

        return ['relationship' => $relationship, 'object_id' => $id, 'total' => $total, 'connected' => array_map(static fn ($item) => $item instanceof \WP_Post ? ['id' => $item->ID, 'title' => $item->post_title, 'type' => $item->post_type] : ($item instanceof \WP_Term ? ['id' => $item->term_id, 'title' => $item->name, 'type' => $item->taxonomy] : ($item instanceof \WP_User ? ['id' => $item->ID, 'title' => $item->display_name, 'type' => 'user'] : $item)), $items)];
    }

    // Values.

    public static function getValues(array $in)
    {
        $target = self::scope(self::resolve((string) ($in['object'] ?? ''), false), (string) ($in['group'] ?? ''));

        if (is_wp_error($target)) {
            return $target;
        }

        $names = !empty($in['fields']) ? array_map('strval', (array) $in['fields']) : array_keys($target['fields']);

        if (!empty($in['group'])) {
            $names = array_values(array_intersect($names, array_keys($target['fields'])));
        }

        $out = [];

        foreach ($names as $name) {
            $out[$name] = rwmb_meta($name, $target['args'] + ['raw' => true], $target['id']);
        }

        return ['object' => $in['object'], 'values' => (object) $out, 'fields' => array_values($target['fields'])];
    }

    // Shared.

    public static function ready(string $kind): ?WP_Error
    {
        return post_type_exists(self::TYPES[$kind]) ? null : new WP_Error('nomimcp_mb_ext', __('MB Custom Post Types & Custom Taxonomies is not active.', 'nomimcp'));
    }

    /**
     * @return \WP_Post[]
     */
    private static function posts(string $kind): array
    {
        return get_posts(['post_type' => self::TYPES[$kind], 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC']);
    }

    public static function find(string $kind, string $slug): ?\WP_Post
    {
        if ($slug === '' || !post_type_exists(self::TYPES[$kind])) {
            return null;
        }

        foreach (self::posts($kind) as $post) {
            $settings = self::decode($post);

            if ($post->post_name === $slug || ($settings['slug'] ?? ($settings['id'] ?? null)) === $slug) {
                return $post;
            }
        }

        return null;
    }

    public static function decode(\WP_Post $post): array
    {
        $settings = json_decode((string) $post->post_content, true);

        if (!\is_array($settings)) {
            $settings = (array) get_post_meta($post->ID, 'settings', true);
        }

        return $settings;
    }

    private static function summary(\WP_Post $post): array
    {
        $settings = self::decode($post);
        $slug     = (string) ($settings['slug'] ?? $post->post_name);

        return ['slug' => $slug, 'label' => (string) ($settings['label'] ?? $post->post_title), 'registered' => $post->post_type === self::TYPES['post_type'] ? post_type_exists($slug) : taxonomy_exists($slug)];
    }

    /**
     * @return array<string,array> Every field group Meta Box has registered, by ID.
     */
    public static function registered(): array
    {
        $out = [];

        try {
            foreach ((array) rwmb_get_registry('meta_box')->all() as $box) {
                $meta = \is_object($box) && isset($box->meta_box) ? (array) $box->meta_box : (array) $box;

                if (!empty($meta['id'])) {
                    $out[(string) $meta['id']] = $meta;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $out;
    }

    private static function where(array $box): array
    {
        return array_filter(['type' => $box['type'] ?? null, 'post_types' => $box['post_types'] ?? null, 'taxonomies' => $box['taxonomies'] ?? null, 'settings_pages' => $box['settings_pages'] ?? null]);
    }

    /**
     * @return array{kind:string,id:int|string,args:array,fields:array<string,array>}|WP_Error
     */
    public static function resolve(string $object, bool $forWrite)
    {
        if (!preg_match('/^(post|term|user|comment|setting):([A-Za-z0-9_-]+)$/', $object, $m)) {
            return new WP_Error('nomimcp_mb_object', __('"object" is "post:<ID>", "term:<ID>", "user:<ID>", "comment:<ID>" or "setting:<option name>".', 'nomimcp'));
        }

        [, $kind, $id] = $m;

        if ($kind === 'setting') {
            if (!current_user_can('manage_options')) {
                return new WP_Error('nomimcp_forbidden', __('Settings pages need an administrator.', 'nomimcp'));
            }

            $args = ['object_type' => 'setting'];
        } else {
            $id = (int) $id;
            $ok = [
                'post'    => static fn () => get_post($id) && current_user_can($forWrite ? 'edit_post' : 'read_post', $id),
                'term'    => static fn () => get_term($id) instanceof \WP_Term && current_user_can('edit_term', $id),
                'user'    => static fn () => get_userdata($id) && current_user_can('edit_user', $id),
                'comment' => static fn () => get_comment($id) && current_user_can('edit_comment', $id),
            ][$kind]();

            if (!$ok) {
                return new WP_Error('nomimcp_not_found', __('Not found, or your role may not change it.', 'nomimcp'));
            }

            $args = $kind === 'post' ? [] : ['object_type' => $kind];
        }

        $fields = [];

        foreach (self::registered() as $box) {
            $applies = ($kind === 'post' && (empty($box['type']) || $box['type'] === 'post') && empty($box['taxonomies']) && empty($box['settings_pages']) && \in_array(get_post_type($id), (array) ($box['post_types'] ?? ['post']), true))
                || ($kind === 'term' && !empty($box['taxonomies']) && \in_array(get_term($id)->taxonomy, (array) $box['taxonomies'], true))
                || ($kind === 'user' && ($box['type'] ?? '') === 'user')
                || ($kind === 'comment' && ($box['type'] ?? '') === 'comment')
                || ($kind === 'setting' && !empty($box['settings_pages']) && self::pageUsesOption((array) $box['settings_pages'], (string) $id));

            if ($applies) {
                foreach ((array) ($box['fields'] ?? []) as $field) {
                    if (!empty($field['id'])) {
                        $fields[(string) $field['id']] = ['id' => (string) $field['id'], 'name' => (string) ($field['name'] ?? ''), 'type' => (string) ($field['type'] ?? '')];
                    }
                }
            }
        }

        return ['kind' => $kind, 'id' => $id, 'args' => $args, 'fields' => $fields];
    }

    /**
     * Keep only the fields of one field group, which must apply to the object.
     *
     * @param array|WP_Error $target
     *
     * @return array|WP_Error
     */
    public static function scope($target, string $group)
    {
        if (is_wp_error($target) || $group === '') {
            return $target;
        }

        $box = self::registered()[$group] ?? null;

        if (!$box) {
            return new WP_Error('nomimcp_not_found', __('No field group with this id. Use metabox_list_field_groups.', 'nomimcp'));
        }

        $ids              = array_map('strval', array_filter(array_column((array) ($box['fields'] ?? []), 'id')));
        $target['fields'] = array_intersect_key($target['fields'], array_flip($ids));

        if (!$target['fields']) {
            return new WP_Error('nomimcp_mb_group', __('This field group does not apply to this object.', 'nomimcp'));
        }

        return $target;
    }

    private static function pageUsesOption(array $pages, string $option): bool
    {
        foreach ($pages as $page) {
            $post = self::find('settings_page', (string) $page);
            $data = $post ? (array) get_post_meta($post->ID, 'settings_page', true) : [];

            if (($data['option_name'] ?? $page) === $option || $page === $option) {
                return true;
            }
        }

        return false;
    }

    public static function missing(string $kind): WP_Error
    {
        /* translators: %s: kind */
        return new WP_Error('nomimcp_not_found', sprintf(__('No Meta Box %s with this name. List them first to see what exists.', 'nomimcp'), str_replace('_', ' ', $kind)));
    }
}
