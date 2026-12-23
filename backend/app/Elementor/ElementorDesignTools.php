<?php

namespace NomiMCP\Elementor;

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Plugin as El;
use WP_Error;

/**
 * Elementor's design system and templates beyond page content, to read: global classes and
 * variables (Elementor 3.30+ "atomic" styling), the style schema, Theme Builder display conditions,
 * dynamic tags, where items are used, and the setup of Elementor on this site.
 * Its public helpers can be used by add-ons.
 */
final class ElementorDesignTools
{
    public static function tools(): array
    {
        return [
            self::tool('el_list_global_classes', 'List Elementor global classes', 'List the global classes of the site (Elementor 3.30+), in their order, with their styles.', [], [], 'listClasses'),
            self::tool('el_get_style_schema', 'Get Elementor style schema', 'Read which CSS properties global classes and atomic elements take, and the type of each value.', ['property' => ['type' => 'string', 'description' => 'One property, such as "padding". Leave out for the list of names.']], [], 'styleSchema'),
            self::tool('el_list_variables', 'List Elementor variables', 'List the site\'s variables (Elementor 3.30+): colours, fonts and sizes that elements and classes refer to by id.', [], [], 'listVariables'),
            self::tool('el_get_template_conditions', 'Get Elementor display conditions', 'Read where a Theme Builder template (header, footer, single, archive, popup…) is shown, and the conditions Elementor Pro offers.', ['template_id' => ['type' => 'integer']], ['template_id'], 'getConditions'),
            self::tool('el_list_dynamic_tags', 'List Elementor dynamic tags', 'List the dynamic tags (post title, site logo, ACF field, and others) that widgets can show instead of fixed text. Filter by words with "search", by "group" (such as post, site, archive, author, media, woocommerce, acf) or by the kind of setting the tag fits with "category" (such as text, url, image, color, number).', ['search' => ['type' => 'string'], 'group' => ['type' => 'string'], 'category' => ['type' => 'string']], [], 'listTags'),
            self::tool('el_get_dynamic_tag', 'Get Elementor dynamic tag', 'Read one dynamic tag: its group, the kinds of setting it fits (text, url, image…) and its own settings with their choices and defaults, to pass as "tag_settings" to el_apply_dynamic_tag.', ['tag' => ['type' => 'string']], ['tag'], 'getTag'),
            self::tool('el_find_usage', 'Find where Elementor items are used', 'Find the pages and templates that use a global class, variable, global colour, global font, saved template or widget, with the IDs of the elements that use it. Check this before deleting or changing one. For a variable it also lists the global classes that use it. Nothing is changed.', ['kind' => ['type' => 'string', 'enum' => ['class', 'variable', 'color', 'font', 'template', 'widget']], 'id' => ['type' => 'string', 'description' => 'Class id, variable id, colour or font id (such as "primary"), template ID, or widget name (such as "form").'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50]], ['kind', 'id'], 'findUsage'),
            self::tool('el_get_setup', 'Get Elementor setup', 'Check Elementor before building: versions of Elementor and Elementor Pro, whether containers are on, whether the newer atomic elements and their style schema, global classes, variables and interactions are available, the content width and padding, the active breakpoints, and problems found.', [], [], 'setup'),
        ];
    }

    private static function tool(string $name, string $label, string $description, array $input, array $required, string $method): array
    {
        return ['name' => $name, 'label' => $label, 'description' => $description, 'group' => 'Elementor', 'risk' => 'read', 'cap' => 'edit_posts', 'input' => $input, 'required' => $required, 'handler' => [self::class, $method]];
    }

    // Global classes.

    public static function listClasses()
    {
        $repo = self::classes();

        if (is_wp_error($repo)) {
            return $repo;
        }

        [$items, $order] = self::loadClasses($repo);

        return ['classes' => array_values(array_map(static fn ($id) => ['id' => (string) $id, 'label' => (string) ($items[$id]['label'] ?? ''), 'variants' => $items[$id]['variants'] ?? []], array_values(array_filter($order, static fn ($id) => isset($items[$id]))))), 'note' => 'Give an atomic element a class with el_apply_global_class; style values use the shapes from el_get_style_schema.'];
    }

    public static function styleSchema(array $in)
    {
        $class = '\Elementor\Modules\AtomicWidgets\Styles\Style_Schema';

        if (!class_exists($class)) {
            return new WP_Error('nomimcp_el_version', __('The style schema needs Elementor 3.30 or newer.', 'nomimcp'));
        }

        $schema = (array) $class::get();

        if (empty($in['property'])) {
            return ['properties' => array_keys($schema), 'note' => 'Ask for one property to see the shape of its value.'];
        }

        $type = $schema[(string) $in['property']] ?? null;

        if (!$type) {
            return new WP_Error('nomimcp_not_found', __('No style property with this name.', 'nomimcp'));
        }

        return ['property' => (string) $in['property'], 'type' => \is_object($type) && method_exists($type, 'jsonSerialize') ? $type->jsonSerialize() : (\is_object($type) && method_exists($type, 'get_key') ? ['$$type' => $type->get_key()] : $type)];
    }

    // Variables.

    public static function listVariables()
    {
        $repo = self::variablesRepo();

        if (is_wp_error($repo)) {
            return $repo;
        }

        $out = [];

        foreach ((array) ($repo->load()->serialize(true)['data'] ?? []) as $id => $variable) {
            if (empty($variable['deleted'])) {
                $out[] = ['id' => (string) $id, 'type' => self::shortType((string) ($variable['type'] ?? '')), 'label' => (string) ($variable['label'] ?? ''), 'value' => $variable['value'] ?? ''];
            }
        }

        return ['variables' => $out];
    }

    // Templates.

    public static function getConditions(array $in)
    {
        $post    = self::template((int) ($in['template_id'] ?? 0));
        $manager = self::conditions();

        if (is_wp_error($post) || is_wp_error($manager)) {
            return is_wp_error($post) ? $post : $manager;
        }

        $offered = [];

        foreach ((array) $manager->get_conditions_config() as $name => $config) {
            $offered[] = ['name' => (string) $name, 'label' => (string) ($config['label'] ?? ''), 'sub_conditions' => array_values((array) ($config['sub_conditions'] ?? []))];
        }

        return ['template_id' => $post->ID, 'type' => (string) get_post_meta($post->ID, '_elementor_template_type', true), 'conditions' => array_values((array) get_post_meta($post->ID, '_elementor_conditions', true)), 'offered' => $offered];
    }

    public static function listTags(array $in)
    {
        if (!class_exists('\Elementor\Plugin')) {
            return new WP_Error('nomimcp_el', __('Elementor is not active.', 'nomimcp'));
        }

        $search   = strtolower((string) ($in['search'] ?? ''));
        $group    = sanitize_key((string) ($in['group'] ?? ''));
        $category = sanitize_key((string) ($in['category'] ?? ''));
        $out      = [];

        foreach ((array) El::$instance->dynamic_tags->get_tags() as $name => $tag) {
            $label      = (string) ($tag['title'] ?? $name);
            $groups     = array_map('strval', (array) ($tag['group'] ?? []));
            $categories = array_values(array_map('strval', (array) ($tag['categories'] ?? [])));

            if ($search !== '' && strpos(strtolower($name . ' ' . $label), $search) === false || $group !== '' && !\in_array($group, $groups, true) || $category !== '' && !\in_array($category, $categories, true)) {
                continue;
            }

            $out[] = ['name' => (string) $name, 'title' => $label, 'group' => \count($groups) === 1 ? $groups[0] : $groups, 'categories' => $categories];
        }

        return ['dynamic_tags' => $out, 'how_to_use' => 'In a classic widget, set "__dynamic__" on the setting, such as {"__dynamic__": {"title": "[elementor-tag id=\\"a1b2c3d\\" name=\\"post-title\\" settings=\\"%7B%7D\\"]"}}. The id is any new 7-character string; settings are URL-encoded JSON.'];
    }

    public static function getTag(array $in)
    {
        if (!class_exists('\Elementor\Plugin')) {
            return new WP_Error('nomimcp_el', __('Elementor is not active.', 'nomimcp'));
        }

        $name = sanitize_key((string) ($in['tag'] ?? ''));
        $info = El::$instance->dynamic_tags->get_tag_info($name);
        $tag  = \is_array($info) ? ($info['instance'] ?? null) : null;

        if (!\is_object($tag)) {
            return new WP_Error('nomimcp_not_found', __('No dynamic tag with this name. Use el_list_dynamic_tags.', 'nomimcp'));
        }

        $settings = [];

        try {
            $controls = (array) $tag->get_controls();
        } catch (\Throwable $e) {
            $controls = [];
        }

        foreach ($controls as $key => $control) {
            if (\in_array($control['type'] ?? '', ['section', 'heading', 'divider', 'raw_html', 'tab', 'tabs'], true)) {
                continue;
            }

            $settings[$key] = array_filter(
                [
                    'label'   => wp_strip_all_tags((string) ($control['label'] ?? '')),
                    'type'    => (string) ($control['type'] ?? ''),
                    'default' => $control['default'] ?? null,
                    'options' => isset($control['options']) && \is_array($control['options']) ? array_keys($control['options']) : null,
                ],
                static fn ($v) => $v !== null && $v !== '' && $v !== []
            );
        }

        $group = method_exists($tag, 'get_group') ? $tag->get_group() : '';

        return [
            'tag'        => $name,
            'title'      => method_exists($tag, 'get_title') ? (string) $tag->get_title() : $name,
            'group'      => $group,
            'categories' => method_exists($tag, 'get_categories') ? array_values((array) $tag->get_categories()) : [],
            'settings'   => (object) $settings,
            'note'       => 'A tag fits a widget setting whose dynamic categories include one of the tag\'s categories. Pass "settings" values as "tag_settings" to el_apply_dynamic_tag.',
        ];
    }

    public static function findUsage(array $in)
    {
        global $wpdb;

        if (!class_exists('\Elementor\Plugin')) {
            return new WP_Error('nomimcp_el', __('Elementor is not active.', 'nomimcp'));
        }

        $kind  = (string) ($in['kind'] ?? '');
        $id    = trim(sanitize_text_field((string) ($in['id'] ?? '')));
        $limit = max(1, min(100, (int) ($in['limit'] ?? 50)));

        if ($id === '') {
            return new WP_Error('nomimcp_missing', __('Give the "id" to look for.', 'nomimcp'));
        }

        // A cheap text search narrows the pages to read; each one is then checked element by element.
        $needles = [
            'class'    => ['"' . $id . '"'],
            'variable' => ['"' . $id . '"'],
            'color'    => ['colors?id=' . $id . '"'],
            'font'     => ['typography?id=' . $id . '"'],
            'template' => ['"template_id"', 'elementor-template'],
            'widget'   => ['"widgetType":"' . $id . '"'],
        ][$kind] ?? null;

        if ($needles === null) {
            return new WP_Error('nomimcp_invalid', __('"kind" is class, variable, color, font, template or widget.', 'nomimcp'));
        }

        // $where repeats a fixed "LIKE %s" condition, one for each needle.
        $where = implode(' OR ', array_fill(0, \count($needles), 'pm.meta_value LIKE %s'));
        $sql   = "SELECT pm.post_id FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') AND ({$where}) ORDER BY p.post_modified DESC LIMIT 500";
        $args  = array_merge([$wpdb->postmeta, $wpdb->posts], array_map(static fn ($needle) => '%' . $wpdb->esc_like($needle) . '%', $needles));
        $ids   = $wpdb->get_col($wpdb->prepare($sql, $args)); // phpcs:ignore WordPress.DB

        $matches = static function (array $element) use ($kind, $id): bool {
            $set = (array) ($element['settings'] ?? []);

            switch ($kind) {
                case 'class':
                    return \in_array($id, array_map('strval', (array) ($set['classes']['value'] ?? [])), true);
                case 'variable':
                    $refs = [];
                    self::variableRefs([$set, $element['styles'] ?? []], $refs);

                    return \in_array($id, $refs, true);
                case 'color':
                case 'font':
                    return \in_array('globals/' . ($kind === 'color' ? 'colors' : 'typography') . '?id=' . $id, (array) ($set['__globals__'] ?? []), true);
                case 'template':
                    if ((string) ($set['template_id'] ?? '') === $id) {
                        return true;
                    }

                    return (bool) preg_match('/elementor-template\s+id=[\'"]?' . preg_quote($id, '/') . '\b/', (string) wp_json_encode($set));
                default:
                    return ($element['widgetType'] ?? '') === $id;
            }
        };

        $used = [];

        foreach (array_map('intval', $ids) as $postId) {
            if (\count($used) >= $limit) {
                break;
            }

            if (!current_user_can('edit_post', $postId)) {
                continue;
            }

            $data = get_post_meta($postId, '_elementor_data', true);
            $data = \is_string($data) ? json_decode($data, true) : $data;
            $hits = [];

            self::walk(
                \is_array($data) ? $data : [],
                static function (array $element) use ($matches, &$hits) {
                    if ($matches($element)) {
                        $hits[] = (string) ($element['id'] ?? '');
                    }

                    return $element;
                }
            );

            if ($hits) {
                $used[] = ['post_id' => $postId, 'title' => get_the_title($postId), 'post_type' => get_post_type($postId), 'status' => get_post_status($postId), 'element_ids' => \array_slice($hits, 0, 20), 'count' => \count($hits)];
            }
        }

        $out = ['kind' => $kind, 'id' => $id, 'used_in' => $used, 'pages' => \count($used), 'truncated' => \count($used) >= $limit];

        if ($kind === 'variable') {
            $repo = self::classes();
            $out['classes'] = [];

            if (!is_wp_error($repo)) {
                foreach (self::loadClasses($repo)[0] as $classId => $class) {
                    $refs = [];
                    self::variableRefs($class['variants'] ?? [], $refs);

                    if (\in_array($id, $refs, true)) {
                        $out['classes'][] = ['id' => (string) $classId, 'label' => (string) ($class['label'] ?? '')];
                    }
                }
            }
        }

        $out['note'] = $used || !empty($out['classes']) ? 'Nothing was changed.' : 'Not used on any page or template you can edit. Nothing was changed.';

        return $out;
    }

    /**
     * Collect the variable ids a value refers to, at any depth (typed values such as
     * {"$$type": "global-color-variable", "value": "e-gv-1a2b"}).
     *
     * @param mixed    $value
     * @param string[] $out
     */
    public static function variableRefs($value, array &$out): void
    {
        if (!\is_array($value)) {
            return;
        }

        if (\is_string($value['$$type'] ?? null) && substr($value['$$type'], -9) === '-variable' && \is_string($value['value'] ?? null)) {
            $out[] = $value['value'];

            return;
        }

        foreach ($value as $item) {
            self::variableRefs($item, $out);
        }
    }

    public static function setup(): array
    {
        $plugin      = class_exists('\Elementor\Plugin') ? El::$instance : null;
        $feature     = static function (string $name) use ($plugin): bool {
            try {
                return $plugin && isset($plugin->experiments) && (bool) $plugin->experiments->is_feature_active($name);
            } catch (\Throwable $e) {
                return false;
            }
        };
        $version     = \defined('ELEMENTOR_VERSION') ? (string) ELEMENTOR_VERSION : '';
        $atomicCode  = class_exists('\Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base');
        $atomic      = $atomicCode && $feature('e_atomic_elements');
        $kitValue    = static function (string $key) use ($plugin) {
            try {
                return $plugin ? $plugin->kits_manager->get_current_settings($key) : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $breakpoints = ['desktop'];

        foreach ((array) $kitValue('active_breakpoints') as $breakpoint) {
            if (\is_string($breakpoint) && $breakpoint !== '') {
                $breakpoints[] = strpos($breakpoint, 'viewport_') === 0 ? substr($breakpoint, 9) : $breakpoint;
            }
        }

        $out = [
            'elementor'     => $version,
            'elementor_pro' => \defined('ELEMENTOR_PRO_VERSION') ? (string) \constant('ELEMENTOR_PRO_VERSION') : false,
            'containers'    => $feature('container'),
            'atomic'        => [
                'elements'       => $atomic,
                'style_schema'   => $atomic && class_exists('\Elementor\Modules\AtomicWidgets\Styles\Style_Schema'),
                'global_classes' => $atomic && class_exists('\Elementor\Modules\GlobalClasses\Global_Classes_Repository'),
                'variables'      => $atomic && class_exists('\Elementor\Modules\Variables\Storage\Variables_Repository') && $feature('e_variables'),
                'interactions'   => $atomic,
            ],
            'content_width'   => $kitValue('container_width'),
            'content_padding' => $kitValue('container_padding'),
            'breakpoints'     => array_values(array_unique($breakpoints)),
            'issues'          => [],
        ];

        if ($atomicCode && !$atomic) {
            $out['issues'][] = 'The atomic elements are installed but switched off. They are switched on under Elementor → Settings → Features ("Atomic Widgets"); until then build with classic widgets.';
        } elseif (!$atomic) {
            $out['issues'][] = 'This Elementor has no atomic elements, so global classes, variables, element styles and interactions are not available. Build with classic widgets and the global colours and fonts.';
        }

        if (!$out['containers']) {
            $out['issues'][] = 'Containers are off, so layouts are sections with columns.';
        }

        if (!$out['elementor_pro']) {
            $out['issues'][] = 'Elementor Pro is not active: no Theme Builder (headers, footers, display conditions) and no Pro widgets such as forms, menus or loops.';
        }

        return $out;
    }

    // Shared.

    /**
     * @return object|WP_Error
     */
    public static function kit()
    {
        if (!class_exists('\Elementor\Plugin')) {
            return new WP_Error('nomimcp_el', __('Elementor is not active.', 'nomimcp'));
        }

        $kit = El::$instance->kits_manager->get_active_kit();

        return $kit && $kit->get_main_id() ? $kit : new WP_Error('nomimcp_el_kit', __('Elementor has no active site settings yet. Open Elementor → Site Settings once.', 'nomimcp'));
    }

    /**
     * @return object|WP_Error
     */
    public static function classes()
    {
        $class = '\Elementor\Modules\GlobalClasses\Global_Classes_Repository';

        return class_exists($class) && method_exists($class, 'make') ? $class::make() : new WP_Error('nomimcp_el_version', __('Global classes need Elementor 3.30 or newer with its new editor features switched on.', 'nomimcp'));
    }

    /**
     * @return array{0:array<string,array>,1:string[]} Classes by id, and their order.
     */
    public static function loadClasses($repo): array
    {
        $all = $repo->all();

        return [(array) $all->get_items()->all(), array_values(array_map('strval', (array) $all->get_order()->all()))];
    }

    /**
     * @return object|WP_Error
     */
    public static function variablesRepo()
    {
        $kit   = self::kit();
        $class = '\Elementor\Modules\Variables\Storage\Variables_Repository';

        if (is_wp_error($kit)) {
            return $kit;
        }

        return class_exists($class) ? new $class($kit) : new WP_Error('nomimcp_el_version', __('Variables need Elementor 3.30 or newer with its new editor features switched on.', 'nomimcp'));
    }

    private static function shortType(string $type): string
    {
        return ['global-color-variable' => 'color', 'global-font-variable' => 'font', 'global-size-variable' => 'size'][$type] ?? $type;
    }

    /**
     * @return \WP_Post|WP_Error
     */
    public static function template(int $id)
    {
        $post = get_post($id);

        return $post && $post->post_type === 'elementor_library' && $post->post_status !== 'trash' && current_user_can('edit_post', $id) ? $post : new WP_Error('nomimcp_not_found', __('Template not found. Use el_list_templates.', 'nomimcp'));
    }

    /**
     * @return object|WP_Error Elementor Pro's display-conditions manager.
     */
    public static function conditions()
    {
        try {
            $module  = class_exists('\ElementorPro\Modules\ThemeBuilder\Module') ? \ElementorPro\Modules\ThemeBuilder\Module::instance() : null;
            $manager = $module ? $module->get_conditions_manager() : null;
        } catch (\Throwable $e) {
            $manager = null;
        }

        return $manager ?: new WP_Error('nomimcp_el_pro', __('Display conditions need Elementor Pro with its Theme Builder.', 'nomimcp'));
    }

    public static function walk(array $elements, callable $fn): array
    {
        foreach ($elements as $i => $element) {
            $element = $fn($element);

            if (!empty($element['elements'])) {
                $element['elements'] = self::walk((array) $element['elements'], $fn);
            }

            $elements[$i] = $element;
        }

        return $elements;
    }
}
