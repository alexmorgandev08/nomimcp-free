<?php

namespace NomiMCP\Blocks;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;
use WP_Theme_JSON_Resolver;

/**
 * The Site Editor: templates, template parts, navigation menus, synced patterns and global styles.
 *
 * Their content is made of blocks, so once one has a post ID the block tools edit it.
 */
final class SiteEditorTools
{
    public static function tools(): array
    {
        $kind = ['type' => 'string', 'enum' => ['template', 'template_part'], 'default' => 'template'];

        return [
            [
                'name'        => 'list_templates',
                'label'       => 'List templates',
                'description' => 'List the templates or template parts (header, footer, …) of a block theme. Each has a post_id once it has been customized; block tools need that post_id.',
                'group'       => 'Site editor',
                'risk'        => 'read',
                'cap'         => 'edit_theme_options',
                'input'       => ['kind' => $kind],
                'handler'     => [self::class, 'listTemplates'],
            ],
            [
                'name'        => 'get_template',
                'label'       => 'Get template',
                'description' => 'Read a template or template part as a tree of blocks, whether or not it has been customized.',
                'group'       => 'Site editor',
                'risk'        => 'read',
                'cap'         => 'edit_theme_options',
                'input'       => ['id' => ['type' => 'string', 'description' => 'Template ID from list_templates, for example "twentytwentyfive//header".'], 'kind' => $kind],
                'required'    => ['id'],
                'handler'     => [self::class, 'getTemplate'],
            ],
            [
                'name'        => 'customize_template',
                'label'       => 'Customize template',
                'description' => 'Make an editable copy of a theme template or template part and return its post_id for the block tools. The copy replaces the theme\'s version on the site; undoing this action brings the theme\'s version back.',
                'group'       => 'Site editor',
                'risk'        => 'admin',
                'cap'         => 'edit_theme_options',
                'input'       => ['id' => ['type' => 'string'], 'kind' => $kind],
                'required'    => ['id'],
                'handler'     => [self::class, 'customizeTemplate'],
            ],
            [
                'name'        => 'list_navigation_menus',
                'label'       => 'List navigation menus',
                'description' => 'List the navigation menus of a block theme. Their links are blocks (core/navigation-link, core/navigation-submenu); read and change them with the block tools and the post_id.',
                'group'       => 'Site editor',
                'risk'        => 'read',
                'cap'         => 'edit_theme_options',
                'input'       => [],
                'handler'     => [self::class, 'listNavigation'],
            ],
            [
                'name'        => 'list_synced_patterns',
                'label'       => 'List synced patterns',
                'description' => 'List synced patterns (reusable blocks) saved on this site. Place one in content with a core/block block and {"ref": post_id}.',
                'group'       => 'Site editor',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['search' => ['type' => 'string']],
                'handler'     => [self::class, 'listSynced'],
            ],
            [
                'name'        => 'create_synced_pattern',
                'label'       => 'Create synced pattern',
                'description' => 'Save blocks as a synced pattern that can be reused across the site. Editing it later changes every place it is used.',
                'group'       => 'Site editor',
                'risk'        => 'write',
                'cap'         => 'publish_posts',
                'input'       => [
                    'title'  => ['type' => 'string'],
                    'blocks' => ['type' => 'array', 'items' => ['type' => 'object']],
                ],
                'required' => ['title', 'blocks'],
                'handler'  => [self::class, 'createSynced'],
            ],
            [
                'name'        => 'get_global_styles',
                'label'       => 'Get global styles',
                'description' => 'Read the site-wide styles: the colour palette, font sizes and spacing scale that blocks can use by name, and the style changes made in the Site Editor.',
                'group'       => 'Site editor',
                'risk'        => 'read',
                'cap'         => 'edit_theme_options',
                'input'       => [],
                'handler'     => [self::class, 'getGlobalStyles'],
            ],
            [
                'name'        => 'update_global_styles',
                'label'       => 'Update global styles',
                'description' => 'Change site-wide styles, in theme.json format. Only what you send changes, for example {"styles": {"color": {"background": "#ffffff"}, "elements": {"link": {"color": {"text": "#0055aa"}}}}}. Set a value to null to remove it. Custom CSS is not accepted.',
                'group'       => 'Site editor',
                'risk'        => 'admin',
                'cap'         => 'edit_theme_options',
                'input'       => [
                    'styles'   => ['type' => 'object', 'description' => 'The "styles" part of theme.json.'],
                    'settings' => ['type' => 'object', 'description' => 'The "settings" part of theme.json, for example a custom colour palette.'],
                ],
                'handler' => [self::class, 'updateGlobalStyles'],
            ],
        ];
    }

    public static function listTemplates(array $in)
    {
        if (!wp_is_block_theme()) {
            return new WP_Error('nomimcp_classic_theme', __('The active theme is not a block theme, so it has no editable templates. Use the menu and post tools instead.', 'nomimcp'));
        }

        $type      = self::type($in);
        $templates = [];

        foreach (get_block_templates([], $type) as $template) {
            $templates[] = [
                'id'          => $template->id,
                'title'       => \is_string($template->title) ? $template->title : $template->slug,
                'description' => (string) $template->description,
                'area'        => $type === 'wp_template_part' ? (string) $template->area : null,
                'source'      => $template->source === 'custom' ? 'customized' : 'theme',
                'post_id'     => $template->wp_id ?: null,
            ];
        }

        return ['kind' => $type === 'wp_template' ? 'template' : 'template_part', 'templates' => $templates];
    }

    public static function getTemplate(array $in)
    {
        $template = get_block_template((string) ($in['id'] ?? ''), self::type($in));

        if (!$template) {
            return new WP_Error('nomimcp_not_found', __('Template not found. Use list_templates to see the IDs.', 'nomimcp'));
        }

        return [
            'id'      => $template->id,
            'title'   => \is_string($template->title) ? $template->title : $template->slug,
            'source'  => $template->source === 'custom' ? 'customized' : 'theme',
            'post_id' => $template->wp_id ?: null,
        ] + Tree::describe(Tree::parse((string) $template->content));
    }

    public static function customizeTemplate(array $in)
    {
        $type     = self::type($in);
        $template = get_block_template((string) ($in['id'] ?? ''), $type);

        if (!$template) {
            return new WP_Error('nomimcp_not_found', __('Template not found. Use list_templates to see the IDs.', 'nomimcp'));
        }

        if ($template->wp_id) {
            return ['id' => $template->id, 'post_id' => $template->wp_id, 'already_customized' => true];
        }

        $terms = ['wp_theme' => $template->theme];

        if ($type === 'wp_template_part' && $template->area) {
            $terms['wp_template_part_area'] = $template->area;
        }

        $postId = wp_insert_post(wp_slash([
            'post_type'    => $type,
            'post_status'  => 'publish',
            'post_name'    => $template->slug,
            'post_title'   => \is_string($template->title) ? $template->title : $template->slug,
            'post_excerpt' => (string) $template->description,
            'post_content' => (string) $template->content,
            'tax_input'    => $terms,
        ]), true);

        if (is_wp_error($postId)) {
            return $postId;
        }

        // tax_input is skipped for users without the taxonomy's capability, so set the terms directly.
        foreach ($terms as $taxonomy => $term) {
            wp_set_object_terms($postId, $term, $taxonomy);
        }

        Recorder::snapshotCreatedPost($postId);

        return ['id' => $template->id, 'post_id' => $postId, '_summary' => sprintf('Made an editable copy of %s "%s"', $type === 'wp_template' ? 'template' : 'template part', $template->slug)];
    }

    public static function listNavigation(): array
    {
        $menus = get_posts(['post_type' => 'wp_navigation', 'post_status' => ['publish', 'draft'], 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC']);

        return ['menus' => array_map(static fn ($menu) => [
            'post_id' => $menu->ID,
            'title'   => $menu->post_title,
            'status'  => $menu->post_status,
            'links'   => substr_count($menu->post_content, '<!-- wp:navigation-link') + substr_count($menu->post_content, '<!-- wp:navigation-submenu'),
        ], $menus)];
    }

    public static function listSynced(array $in): array
    {
        $patterns = get_posts(['post_type' => 'wp_block', 'post_status' => 'publish', 'numberposts' => 100, 's' => (string) ($in['search'] ?? '')]);

        return ['patterns' => array_map(static fn ($pattern) => [
            'post_id'  => $pattern->ID,
            'title'    => $pattern->post_title,
            'synced'   => get_post_meta($pattern->ID, 'wp_pattern_sync_status', true) !== 'unsynced',
            'modified' => $pattern->post_modified,
        ], $patterns)];
    }

    public static function createSynced(array $in)
    {
        $blocks = Markup::buildAll((array) ($in['blocks'] ?? []));

        if (is_wp_error($blocks)) {
            return $blocks;
        }

        $postId = wp_insert_post(wp_slash([
            'post_type'    => 'wp_block',
            'post_status'  => 'publish',
            'post_title'   => (string) $in['title'],
            'post_content' => Tree::serialize($blocks),
        ]), true);

        if (is_wp_error($postId)) {
            return $postId;
        }

        Recorder::snapshotCreatedPost($postId);

        return ['post_id' => $postId, 'title' => get_the_title($postId), 'use_as' => ['name' => 'core/block', 'attributes' => ['ref' => $postId]], '_summary' => sprintf('Created synced pattern "%s"', $in['title'])];
    }

    public static function getGlobalStyles(): array
    {
        $settings = wp_get_global_settings();
        $presets  = static fn ($list) => array_map(static fn ($item) => array_intersect_key($item, array_flip(['slug', 'name', 'color', 'size', 'gradient', 'fontFamily'])), array_merge(...array_values(array_filter((array) $list, 'is_array')) ?: [[]]));
        $user     = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data();

        return [
            'block_theme' => wp_is_block_theme(),
            'presets'     => [
                'colors'     => $presets($settings['color']['palette'] ?? []),
                'gradients'  => $presets($settings['color']['gradients'] ?? []),
                'font_sizes' => $presets($settings['typography']['fontSizes'] ?? []),
                'fonts'      => $presets($settings['typography']['fontFamilies'] ?? []),
                'spacing'    => $presets(['x' => $settings['spacing']['spacingSizes']['theme'] ?? ($settings['spacing']['spacingSizes'] ?? [])]),
            ],
            'layout'      => $settings['layout'] ?? (object) [],
            'styles'      => wp_get_global_styles() ?: (object) [],
            'customized'  => ['styles' => $user['styles'] ?? (object) [], 'settings' => $user['settings'] ?? (object) []],
        ];
    }

    public static function updateGlobalStyles(array $in)
    {
        if (!wp_theme_has_theme_json()) {
            return new WP_Error('nomimcp_no_theme_json', __('The active theme does not support global styles.', 'nomimcp'));
        }

        $changes = array_filter(['styles' => $in['styles'] ?? null, 'settings' => $in['settings'] ?? null], 'is_array');

        if (!$changes) {
            return new WP_Error('nomimcp_missing', __('Send "styles" or "settings".', 'nomimcp'));
        }

        if (self::hasCustomCss($changes['styles'] ?? [])) {
            return new WP_Error('nomimcp_custom_css', __('AI apps cannot add, change or remove custom CSS. Use the other style properties of theme.json instead, such as color, spacing or typography.', 'nomimcp'));
        }

        // Creates the post that holds the Site Editor's style changes, if the site has none yet.
        $postId = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
        $post   = get_post($postId);

        if (!$post) {
            return new WP_Error('nomimcp_global_styles', __('Could not open the global styles of this theme.', 'nomimcp'));
        }

        $current = json_decode($post->post_content, true) ?: [];
        $merged  = self::merge($current, $changes);
        $merged += ['version' => \WP_Theme_JSON::LATEST_SCHEMA, 'isGlobalStylesUserThemeJSON' => true];

        // Drops custom CSS and anything else that is unsafe or that theme.json does not allow.
        $clean = \WP_Theme_JSON::remove_insecure_properties($merged, 'custom');
        // Custom CSS that a person added in the Site Editor stays as it was.
        $clean['styles'] = self::keepCustomCss((array) ($clean['styles'] ?? []), (array) ($current['styles'] ?? []));
        $clean['isGlobalStylesUserThemeJSON'] = true;

        Recorder::snapshotPost($postId, ['post_content']);

        // The styles were cleaned above. WordPress's own filter would do it again and drop that person's CSS too.
        $filtered = remove_filter('content_save_pre', 'wp_filter_global_styles_post', 9);

        // Encoded like the Site Editor does, so that the HTML filter leaves the JSON alone.
        $saved = wp_update_post(wp_slash(['ID' => $postId, 'post_content' => wp_json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)]), true);

        if ($filtered) {
            add_filter('content_save_pre', 'wp_filter_global_styles_post', 9);
        }

        if (is_wp_error($saved)) {
            return $saved;
        }

        wp_clean_theme_json_cache();
        WP_Theme_JSON_Resolver::clean_cached_data();

        return ['customized' => ['styles' => $clean['styles'] ?? (object) [], 'settings' => $clean['settings'] ?? (object) []], '_summary' => 'Changed global styles'];
    }

    /**
     * Whether a "styles" tree has a custom CSS entry at any depth: for the site, a block, a variation or a screen size.
     */
    private static function hasCustomCss(array $styles): bool
    {
        foreach ($styles as $key => $value) {
            if ($key === 'css' || (\is_array($value) && self::hasCustomCss($value))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Put the custom CSS entries of the saved styles back into the new ones.
     */
    private static function keepCustomCss(array $styles, array $saved): array
    {
        foreach ($saved as $key => $value) {
            if ($key === 'css') {
                $styles['css'] = $value;
            } elseif (\is_array($value) && self::hasCustomCss($value)) {
                $styles[$key] = self::keepCustomCss((array) ($styles[$key] ?? []), $value);
            }
        }

        return $styles;
    }

    /**
     * Deep merge where null removes a key and lists are replaced whole.
     */
    private static function merge(array $base, array $changes): array
    {
        foreach ($changes as $key => $value) {
            if ($value === null) {
                unset($base[$key]);
            } elseif (\is_array($value) && !array_is_list($value) && isset($base[$key]) && \is_array($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = \is_array($value) ? self::withoutNulls($value) : $value;
            }
        }

        return $base;
    }

    private static function withoutNulls(array $value): array
    {
        foreach ($value as $key => $item) {
            if ($item === null) {
                unset($value[$key]);
            } elseif (\is_array($item)) {
                $value[$key] = self::withoutNulls($item);
            }
        }

        return $value;
    }

    private static function type(array $in): string
    {
        return ($in['kind'] ?? 'template') === 'template_part' ? 'wp_template_part' : 'wp_template';
    }
}
