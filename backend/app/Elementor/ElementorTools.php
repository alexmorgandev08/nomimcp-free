<?php

namespace NomiMCP\Elementor;

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Plugin as El;
use WP_Error;

/**
 * Elementor: read a page's element tree, widget schemas, templates and the site's global colours
 * and fonts, and check a page for problems. Nothing here changes a page.
 * Its public helpers can be used by add-ons.
 */
final class ElementorTools
{
    /**
 * Control types that are editor layout, not settings.
*/
    private const UI_CONTROLS = ['section', 'tab', 'tabs', 'heading', 'divider', 'raw_html', 'alert', 'notice', 'deprecated_notice', 'button', 'promotion_control'];

    private const RESPONSIVE_SUFFIX = '/_(widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile)$/';

    private const MAX_NODES = 500;

    public static function tools(): array
    {
        $post = ['post_id' => ['type' => 'integer', 'description' => 'ID of the page, post or Elementor template.']];

        return [
            self::tool('el_list_widgets', 'List Elementor widgets', 'List the Elementor widgets available on this site.', ['search' => ['type' => 'string'], 'category' => ['type' => 'string']], [], 'listWidgets'),
            self::tool('el_get_widget_schema', 'Get Elementor widget settings', 'Get the settings a widget or a container accepts: name, type, default and choices. Use "container" for containers. Read this before setting anything you are not sure about.', ['widget' => ['type' => 'string'], 'search' => ['type' => 'string', 'description' => 'Only settings whose name or label contains this.']], ['widget'], 'widgetSchema'),
            self::tool('el_get_page', 'Get Elementor page', 'Read an Elementor page as a tree of containers and widgets, each with its ID and settings.', $post + ['element_id' => ['type' => 'string', 'description' => 'Only this element and what is inside it.'], 'depth' => ['type' => 'integer', 'minimum' => 0]], ['post_id'], 'getPage'),
            self::tool('el_list_interactions', 'List Elementor interactions', 'List the interactions (animations on load, on scroll, on hover or on click) of one atomic element, with their index.', $post + ['element_id' => ['type' => 'string']], ['post_id', 'element_id'], 'listInteractions'),
            self::tool('el_list_templates', 'List Elementor templates', 'List saved Elementor templates: pages, sections, containers and, with Elementor Pro, headers, footers and others, most recently changed first. Filter by "type", "status" ("any" for all but trash) or words in the title with "search".', ['type' => ['type' => 'string'], 'status' => ['type' => 'string', 'enum' => ['publish', 'draft', 'private', 'any'], 'default' => 'publish'], 'search' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 100]], [], 'listTemplates'),
            self::tool('el_get_site_settings', 'Get Elementor site settings', 'Read Elementor\'s global colours and fonts and main layout settings. Use the global colours and fonts in widgets instead of fixed values.', [], [], 'getKit'),
            self::tool('el_lint_page', 'Check Elementor page', 'Check an Elementor page or template for problems without changing it: widgets whose plugin is off, settings the widget does not have, empty containers, IDs used twice, global colours, fonts, classes, variables or dynamic tags that no longer exist, images with no picture or no alt text, buttons that link nowhere, more than one H1, very deep nesting and colours set as fixed values instead of globals. Each issue has a level (error, warning or info) and the element ID to fix.', $post, ['post_id'], 'lintPage'),
        ];
    }

    private static function tool(string $name, string $label, string $description, array $input, array $required, string $method): array
    {
        return ['name' => $name, 'label' => $label, 'description' => $description, 'group' => 'Elementor', 'risk' => 'read', 'cap' => 'edit_posts', 'input' => $input, 'required' => $required, 'handler' => [self::class, $method]];
    }

    public static function listWidgets(array $in): array
    {
        $search = strtolower((string) ($in['search'] ?? ''));
        $out    = [];

        foreach (El::$instance->widgets_manager->get_widget_types() as $widget) {
            $row = ['widget' => $widget->get_name(), 'title' => $widget->get_title(), 'categories' => $widget->get_categories()];

            if (!empty($in['category']) && !\in_array($in['category'], $row['categories'], true)) {
                continue;
            }

            if ($search !== '' && strpos(strtolower($row['widget'] . ' ' . $row['title'] . ' ' . implode(' ', (array) $widget->get_keywords())), $search) === false) {
                continue;
            }

            if (\is_callable([$widget, 'show_in_panel']) && !$widget->show_in_panel()) {
                continue;
            }

            $out[] = $row;
        }

        return ['widgets' => $out, 'containers' => self::containersActive() ? 'Use type "container" for layout.' : 'This site uses sections and columns; containers you add are stored as a section with one column.'];
    }

    public static function widgetSchema(array $in)
    {
        $type = self::elementType((string) ($in['widget'] ?? ''));

        if (!$type) {
            return new WP_Error('nomimcp_el_widget', __('Unknown widget. Use el_list_widgets to see the names.', 'nomimcp'));
        }

        $search   = strtolower((string) ($in['search'] ?? ''));
        $controls = [];

        foreach ($type->get_controls() as $name => $control) {
            if (\in_array($control['type'] ?? '', self::UI_CONTROLS, true) || preg_match(self::RESPONSIVE_SUFFIX, $name)) {
                continue;
            }

            $label = wp_strip_all_tags((string) ($control['label'] ?? ''));

            if ($search !== '' && strpos(strtolower($name . ' ' . $label), $search) === false) {
                continue;
            }

            $row = array_filter(
                [
                    'label'      => $label,
                    'type'       => $control['type'] ?? '',
                    'tab'        => $control['tab'] ?? '',
                    'default'    => $control['default'] ?? null,
                    'options'    => isset($control['options']) && \is_array($control['options']) ? array_keys($control['options']) : null,
                    'responsive' => !empty($control['responsive']) || !empty($control['is_responsive']) ? 'Add _tablet or _mobile to the name for other screen sizes.' : null,
                    'fields'     => isset($control['fields']) && \is_array($control['fields']) ? array_values(array_filter(array_map(static fn ($f) => $f['name'] ?? null, $control['fields']))) : null,
                ],
                static fn ($v) => $v !== null && $v !== '' && $v !== []
            );

            $controls[$name] = $row;
        }

        return [
            'widget'   => $type->get_name(),
            'title'    => $type->get_title(),
            'settings' => $controls,
            'count'    => \count($controls),
            'value_shapes' => [
                'slider/dimensions' => '{"unit": "px", "size": 20} or {"unit": "px", "top": "10", "right": "10", "bottom": "10", "left": "10", "isLinked": true}',
                'media'             => '{"id": 123, "url": "https://…"}',
                'url'               => '{"url": "https://…", "is_external": "", "nofollow": ""}',
                'global colour or font' => 'Put it under "__globals__": {"title_color": "globals/colors?id=primary"}',
            ],
        ];
    }

    public static function getPage(array $in)
    {
        $document = self::document($in);

        if (is_wp_error($document)) {
            return $document;
        }

        $elements = self::elements($document);

        if (!empty($in['element_id'])) {
            $found = self::find($elements, (string) $in['element_id']);

            if (!$found) {
                return self::missing();
            }

            $elements = [$found];
        }

        $count = 0;

        return [
            'post_id'        => $document->get_main_id(),
            'title'          => get_the_title($document->get_main_id()),
            'built_with_elementor' => (bool) $document->is_built_with_elementor(),
            'page_settings'  => (object) array_diff_key((array) $document->get_settings(), ['post_title' => 1, 'post_status' => 1]),
            'elements'       => self::describe($elements, (int) ($in['depth'] ?? 99), $count),
            'truncated'      => $count >= self::MAX_NODES,
            'edit_link'      => $document->get_edit_url(),
        ];
    }

    public static function listInteractions(array $in)
    {
        $document = self::document($in);

        if (is_wp_error($document)) {
            return $document;
        }

        $element = self::find(self::elements($document), (string) ($in['element_id'] ?? ''));

        if (!$element) {
            return self::missing();
        }

        if (!self::isAtomic($element)) {
            return self::notAtomic();
        }

        $out = [];

        foreach (self::interactions($element) as $index => $item) {
            $value     = (array) ($item['value'] ?? []);
            $animation = (array) ($value['animation']['value'] ?? []);
            $timing    = (array) ($animation['timing_config']['value'] ?? []);
            $out[]     = [
                'index'     => $index,
                'trigger'   => $value['trigger']['value'] ?? null,
                'effect'    => $animation['effect']['value'] ?? null,
                'type'      => $animation['type']['value'] ?? null,
                'direction' => $animation['direction']['value'] ?? null,
                'duration'  => $timing['duration']['value'] ?? null,
                'delay'     => $timing['delay']['value'] ?? null,
                'easing'    => $animation['config']['value']['easing']['value'] ?? null,
            ];
        }

        return ['post_id' => $document->get_main_id(), 'element_id' => $element['id'], 'interactions' => $out];
    }

    public static function listTemplates(array $in): array
    {
        $status = (string) ($in['status'] ?? 'publish');
        $args   = [
            'post_type'   => 'elementor_library',
            'post_status' => $status === 'any' ? ['publish', 'draft', 'private', 'pending', 'future'] : (\in_array($status, ['publish', 'draft', 'private'], true) ? $status : 'publish'),
            'numberposts' => max(1, min(100, (int) ($in['limit'] ?? 100))),
            'orderby'     => 'modified',
        ];

        if (!empty($in['type'])) {
            $args['meta_key']   = '_elementor_template_type'; // phpcs:ignore WordPress.DB.SlowDBQuery
            $args['meta_value'] = sanitize_key($in['type']); // phpcs:ignore WordPress.DB.SlowDBQuery
        }

        if (!empty($in['search'])) {
            $args['s'] = sanitize_text_field((string) $in['search']);
        }

        return ['templates' => array_values(
            array_filter(
                array_map(
                    static function ($post) {
                        $type = (string) get_post_meta($post->ID, '_elementor_template_type', true);

                        return $type === 'kit' || !current_user_can('edit_post', $post->ID) ? null : ['template_id' => $post->ID, 'title' => $post->post_title, 'type' => $type, 'status' => $post->post_status, 'modified' => $post->post_modified];
                    },
                    get_posts($args)
                )
            )
        )
        ];
    }

    public static function getKit()
    {
        $kit = El::$instance->kits_manager->get_active_kit();

        if (!$kit || !$kit->get_main_id()) {
            return new WP_Error('nomimcp_el_kit', __('Elementor has no active site settings yet. Open Elementor → Site Settings once.', 'nomimcp'));
        }

        $settings = (array) $kit->get_settings();
        $colors   = static fn ($list, string $group) => array_map(static fn ($c) => ['id' => $c['_id'] ?? '', 'title' => $c['title'] ?? '', 'color' => $c['color'] ?? '', 'use_as' => 'globals/colors?id=' . ($c['_id'] ?? '')], (array) $list);
        $fonts    = static fn ($list) => array_map(static fn ($f) => ['id' => $f['_id'] ?? '', 'title' => $f['title'] ?? '', 'family' => $f['typography_font_family'] ?? '', 'weight' => $f['typography_font_weight'] ?? '', 'size' => $f['typography_font_size'] ?? null, 'use_as' => 'globals/typography?id=' . ($f['_id'] ?? '')], (array) $list);

        return [
            'kit_id'        => $kit->get_main_id(),
            'system_colors' => $colors($settings['system_colors'] ?? [], 'system'),
            'custom_colors' => $colors($settings['custom_colors'] ?? [], 'custom'),
            'system_fonts'  => $fonts($settings['system_typography'] ?? []),
            'custom_fonts'  => $fonts($settings['custom_typography'] ?? []),
            'layout'        => array_intersect_key($settings, array_flip(['container_width', 'container_padding', 'space_between_widgets', 'viewport_md', 'viewport_lg', 'default_page_template'])),
            'containers'    => self::containersActive(),
            'how_to_use'    => 'In a widget, set a global under "__globals__", for example {"__globals__": {"title_color": "globals/colors?id=primary", "typography_typography": "globals/typography?id=primary"}}.',
        ];
    }

    public static function lintPage(array $in)
    {
        $document = self::document($in);

        if (is_wp_error($document)) {
            return $document;
        }

        $kit      = El::$instance->kits_manager->get_active_kit();
        $settings = $kit && $kit->get_main_id() ? (array) $kit->get_settings() : [];
        $colors   = array_column(array_merge((array) ($settings['system_colors'] ?? []), (array) ($settings['custom_colors'] ?? [])), '_id');
        $fonts    = array_column(array_merge((array) ($settings['system_typography'] ?? []), (array) ($settings['custom_typography'] ?? [])), '_id');
        $classes  = ElementorDesignTools::listClasses();
        $classes  = is_wp_error($classes) ? null : array_column($classes['classes'], 'id');
        $vars     = ElementorDesignTools::listVariables();
        $vars     = is_wp_error($vars) ? null : array_column($vars['variables'], 'id');

        $issues = [];
        $seen   = [];
        $stats  = ['elements' => 0, 'h1' => 0, 'fixed_colors' => 0];
        $add    = static function (string $level, string $id, string $message) use (&$issues): void {
            if (\count($issues) < 200) {
                $issues[] = ['level' => $level, 'element_id' => $id, 'message' => $message];
            }
        };

        $check = static function (array $list, int $depth) use (&$check, &$seen, &$stats, $add, $colors, $fonts, $classes, $vars): void {
            foreach ($list as $element) {
                $element = (array) $element;
                $id      = (string) ($element['id'] ?? '');
                $kind    = (string) ($element['elType'] ?? '');
                $widget  = (string) ($element['widgetType'] ?? '');
                $set     = (array) ($element['settings'] ?? []);
                $name    = $kind === 'widget' ? $widget : $kind;
                $stats['elements']++;

                if (isset($seen[$id])) {
                    $add('error', $id, 'This ID is used by more than one element. Rebuild the page with el_set_page_content, which makes duplicates new.');
                }

                $seen[$id] = true;
                $type      = self::typeOf($element);
                $atomic    = $type && self::isAtomic($element);

                if (!$type) {
                    $add('error', $id, sprintf('"%s" is not available on this site (its plugin may be off), so it shows nothing.', $name));
                } elseif (!$atomic && ($unknown = self::unknownSettings($name, $set))) {
                    $add('warning', $id, sprintf('Settings "%s" do not exist on "%s" and do nothing. See el_get_widget_schema.', implode('", "', \array_slice($unknown, 0, 10)), $name));
                }

                if ($kind !== 'widget' && empty($element['elements']) && $type) {
                    $add('warning', $id, sprintf('Empty %s.', $atomic ? $name : $kind));
                }

                if ($depth === 9) {
                    $add('info', $id, 'Nested more than eight levels deep; a flatter layout is lighter and easier to edit.');
                }

                foreach ((array) ($set['__globals__'] ?? []) as $setting => $global) {
                    if (\is_string($global) && preg_match('#^globals/(colors|typography)\?id=(.+)$#', $global, $m) && !\in_array($m[2], $m[1] === 'colors' ? $colors : $fonts, true)) {
                        $add('error', $id, sprintf('"%s" uses a global %s that no longer exists ("%s"). Pick one from el_get_site_settings.', $setting, $m[1] === 'colors' ? 'colour' : 'font', $m[2]));
                    }
                }

                foreach ($set as $key => $value) {
                    if (\is_string($value) && preg_match('/_color(_hover)?$/', (string) $key) && preg_match('/^(#|rgba?\()/i', $value) && empty($set['__globals__'][$key])) {
                        $stats['fixed_colors']++;
                    }
                }

                foreach ((array) ($set['__dynamic__'] ?? []) as $setting => $tag) {
                    if (\is_string($tag) && preg_match('/name="([^"]+)"/', $tag, $m) && !El::$instance->dynamic_tags->get_tag_info($m[1])) {
                        $add('error', $id, sprintf('"%s" shows the dynamic tag "%s", which is not available on this site.', $setting, $m[1]));
                    }
                }

                if ($atomic && $classes !== null) {
                    $missing = array_diff(array_map('strval', (array) ($set['classes']['value'] ?? [])), $classes, array_map('strval', array_keys((array) ($element['styles'] ?? []))));

                    if ($missing) {
                        $add('error', $id, sprintf('Uses global classes that no longer exist: %s. Take them off with el_apply_global_class and "remove": true.', implode(', ', $missing)));
                    }
                }

                if ($atomic && $vars !== null) {
                    $refs = [];
                    ElementorDesignTools::variableRefs([$set, $element['styles'] ?? []], $refs);

                    $missing = array_diff(array_unique($refs), $vars);

                    if ($missing) {
                        $add('error', $id, sprintf('Uses variables that no longer exist: %s. See el_list_variables.', implode(', ', $missing)));
                    }
                }

                $tag = $widget === 'heading' ? ($set['header_size'] ?? 'h2') : ($widget === 'e-heading' ? ($set['tag'] ?? 'h2') : '');
                $tag = \is_array($tag) ? ($tag['value'] ?? '') : $tag;

                if ($tag === 'h1') {
                    $stats['h1']++;
                }

                if ($widget === 'image') {
                    $image = (array) ($set['image'] ?? []);

                    if (empty($image['id']) && (empty($image['url']) || strpos((string) $image['url'], 'placeholder') !== false) && empty($set['__dynamic__']['image'])) {
                        $add('warning', $id, 'This image shows the placeholder: no picture was chosen.');
                    } elseif (!empty($image['id']) && trim((string) get_post_meta((int) $image['id'], '_wp_attachment_image_alt', true)) === '') {
                        $add('warning', $id, sprintf('The picture (media %d) has no alt text. Set it in the media library.', (int) $image['id']));
                    }
                }

                if ($widget === 'button' && \in_array(trim((string) ($set['link']['url'] ?? '')), ['', '#'], true) && empty($set['__dynamic__']['link'])) {
                    $add('info', $id, 'This button links nowhere.');
                }

                if (!empty($element['elements'])) {
                    $check((array) $element['elements'], $depth + 1);
                }
            }
        };

        $check(self::elements($document), 1);

        $postId = $document->get_main_id();

        if ($stats['h1'] > 1) {
            $add('warning', '', sprintf('%d headings are H1. A page should have one.', $stats['h1']));
        } elseif ($stats['h1'] === 0 && get_post_type($postId) !== 'elementor_library') {
            $add('info', '', 'No H1 heading on the page. Fine if the theme prints the title as H1.');
        }

        if ($stats['fixed_colors'] > 0) {
            $add('info', '', sprintf('%d colour settings use fixed values. Global colours from el_get_site_settings keep the site consistent.', $stats['fixed_colors']));
        }

        $levels = array_count_values(array_column($issues, 'level'));

        return [
            'post_id'  => $postId,
            'title'    => get_the_title($postId),
            'elements' => $stats['elements'],
            'errors'   => $levels['error'] ?? 0,
            'warnings' => $levels['warning'] ?? 0,
            'issues'   => $issues,
            'note'     => 'Nothing was changed.' . ($classes === null || $vars === null ? ' Global classes or variables were not checked: this Elementor does not have them.' : ''),
        ];
    }

    /**
     * @return \Elementor\Core\Base\Document|WP_Error
     */
    public static function document(array $in)
    {
        $postId = (int) ($in['post_id'] ?? 0);
        $post   = get_post($postId);

        if (!$post || !current_user_can('edit_post', $postId) || $post->post_status === 'trash') {
            return new WP_Error('nomimcp_not_found', __('Page not found, or your role may not edit it.', 'nomimcp'));
        }

        $document = El::$instance->documents->get($postId, false);

        if (!$document) {
            return new WP_Error('nomimcp_el_type', __('Elementor cannot edit this kind of content. Enable its post type under Elementor → Settings.', 'nomimcp'));
        }

        return $document;
    }

    public static function elements($document): array
    {
        $data = $document->get_elements_data();

        return \is_array($data) ? $data : [];
    }

    public static function find(array $elements, string $id): ?array
    {
        foreach ($elements as $element) {
            if ($element['id'] === $id) {
                return $element;
            }

            $found = self::find($element['elements'] ?? [], $id);

            if ($found) {
                return $found;
            }
        }

        return null;
    }

    public static function describe(array $elements, int $depth, int &$count): array
    {
        $out = [];

        foreach ($elements as $element) {
            if (++$count > self::MAX_NODES) {
                break;
            }

            $node = ['id' => $element['id'], 'type' => $element['elType']];

            if ($element['elType'] === 'widget') {
                $node['widget'] = $element['widgetType'] ?? '';
            }

            $node['settings'] = (object) self::trim((array) ($element['settings'] ?? []));

            if (!empty($element['styles'])) {
                $node['styles'] = $element['styles'];
            }

            if (self::interactions($element)) {
                $node['interactions'] = \count(self::interactions($element));
            }

            if (!empty($element['elements'])) {
                if ($depth > 0) {
                    $node['children'] = self::describe($element['elements'], $depth - 1, $count);
                } else {
                    $node['children_count'] = \count($element['elements']);
                }
            }

            $out[] = $node;
        }

        return $out;
    }

    private static function trim(array $settings): array
    {
        return array_map(
            static function ($value) {
                if (\is_string($value) && \strlen($value) > 1500) {
                    return mb_strcut($value, 0, 1500) . '…';
                }

                return $value;
            },
            $settings
        );
    }

    /**
     * Setting names the widget does not have, so the caller can correct typos.
     *
     * @return string[]
     */
    public static function unknownSettings(string $widget, array $settings): array
    {
        $type = self::elementType($widget);

        if (!$type) {
            return [];
        }

        $known   = $type->get_controls();
        $unknown = [];

        foreach (array_keys($settings) as $name) {
            $base = preg_replace(self::RESPONSIVE_SUFFIX, '', (string) $name);

            if (!isset($known[$name]) && !isset($known[$base]) && !\in_array($name, ['__globals__', '__dynamic__', '_element_id', '_css_classes'], true) && strpos((string) $name, '_') !== 0) {
                $unknown[] = (string) $name;
            }
        }

        return $unknown;
    }

    /**
     * @return array[] The interaction items of an element.
     */
    public static function interactions(array $element): array
    {
        $raw = $element['interactions'] ?? [];

        if (\is_string($raw) && $raw !== '') {
            $raw = json_decode($raw, true);
        }

        return \is_array($raw) && \is_array($raw['items'] ?? null) ? array_values(array_filter($raw['items'], static fn ($item) => \is_array($item) && ($item['$$type'] ?? '') === 'interaction-item')) : [];
    }

    public static function typeOf(array $element)
    {
        if (($element['elType'] ?? '') === 'widget') {
            return El::$instance->widgets_manager->get_widget_types((string) ($element['widgetType'] ?? '')) ?: null;
        }

        return El::$instance->elements_manager->get_element_types((string) ($element['elType'] ?? '')) ?: null;
    }

    /**
     * Elementor 4's atomic elements keep typed props, their own styles and interactions.
     */
    public static function isAtomic(array $element): bool
    {
        $type = self::typeOf($element);

        if (!$type) {
            return false;
        }

        foreach (['\Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base', '\Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Element_Base'] as $base) {
            if (class_exists($base) && $type instanceof $base) {
                return true;
            }
        }

        return \is_callable([$type, 'get_props_schema']);
    }

    public static function notAtomic(): WP_Error
    {
        return new WP_Error('nomimcp_el_atomic', __('Interactions belong to atomic elements (Elementor 4, such as e-heading or e-div-block). For a classic widget use its Motion Effects settings with el_update_element.', 'nomimcp'));
    }

    private static function elementType(string $name)
    {
        if (\in_array($name, ['container', 'section', 'column'], true)) {
            return El::$instance->elements_manager->get_element_types($name);
        }

        return El::$instance->widgets_manager->get_widget_types($name) ?: null;
    }

    public static function containersActive(): bool
    {
        return (bool) El::$instance->experiments->is_feature_active('container');
    }

    public static function missing(): WP_Error
    {
        return new WP_Error('nomimcp_el_missing', __('No element with this ID on the page. Use el_get_page to see the current IDs.', 'nomimcp'));
    }
}
