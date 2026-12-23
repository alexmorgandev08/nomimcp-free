<?php

namespace NomiMCP\Tools;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use WP_Error;

final class MenuTools
{
    public static function tools(): array
    {
        return [
            [
                'name'        => 'list_menus',
                'label'       => 'List menus',
                'description' => 'List navigation menus with all their items and the theme locations they are shown in.',
                'group'       => 'Menus',
                'risk'        => 'read',
                'cap'         => 'edit_theme_options',
                'input'       => [],
                'handler'     => [self::class, 'list'],
            ],
            [
                'name'        => 'update_menu_items',
                'label'       => 'Update menu items',
                'description' => 'Add, change or remove items of a classic navigation menu. Send only the items to change. An item without "id" is added; "remove": true removes it.',
                'group'       => 'Menus',
                'risk'        => 'admin',
                'cap'         => 'edit_theme_options',
                'input'       => [
                    'menu_id' => ['type' => 'integer'],
                    'items'   => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'properties' => [
                                'id'        => ['type' => 'integer', 'description' => 'Existing menu item ID. Leave out to add a new item.'],
                                'title'     => ['type' => 'string'],
                                'url'       => ['type' => 'string', 'description' => 'For a custom link.'],
                                'object_id' => ['type' => 'integer', 'description' => 'ID of the post, page or category to link to, instead of url.'],
                                'object'    => ['type' => 'string', 'description' => 'What object_id is: "page", "post" or "category".'],
                                'parent'    => ['type' => 'integer', 'description' => 'Menu item ID of the parent, 0 for top level.'],
                                'position'  => ['type' => 'integer'],
                                'remove'    => ['type' => 'boolean'],
                            ],
                        ],
                    ],
                ],
                'required' => ['menu_id', 'items'],
                'handler'  => [self::class, 'update'],
            ],
        ];
    }

    public static function list(): array
    {
        $locations = array_flip(array_filter(get_nav_menu_locations()));
        $menus     = [];

        foreach (wp_get_nav_menus() as $menu) {
            $menus[] = [
                'id'       => $menu->term_id,
                'name'     => $menu->name,
                'location' => $locations[$menu->term_id] ?? null,
                'items'    => self::items($menu->term_id),
            ];
        }

        return ['menus' => $menus];
    }

    public static function update(array $in)
    {
        $menu = wp_get_nav_menu_object((int) ($in['menu_id'] ?? 0));

        if (!$menu) {
            return new WP_Error('nomimcp_not_found', __('Menu not found. Block themes keep navigation in the Site Editor, not in classic menus.', 'nomimcp'));
        }

        $existing = array_column(self::items($menu->term_id), null, 'id');
        Recorder::snapshot('menu', $menu->term_id, 'update', ['items' => array_values($existing)]);

        foreach ((array) ($in['items'] ?? []) as $item) {
            $item = (array) $item;
            $id   = (int) ($item['id'] ?? 0);

            if ($id && !isset($existing[$id])) {
                /* translators: %d: menu item ID */
                return new WP_Error('nomimcp_not_found', sprintf(__('Menu item %d is not part of this menu.', 'nomimcp'), $id));
            }

            if (!empty($item['remove'])) {
                if ($id) {
                    wp_delete_post($id, true);
                }

                continue;
            }

            $current = $existing[$id] ?? ['title' => '', 'url' => '', 'type' => 'custom', 'object' => 'custom', 'object_id' => 0, 'parent' => 0, 'position' => 0, 'target' => '', 'classes' => ''];
            $args    = [
                'menu-item-title'     => $item['title'] ?? $current['title'],
                'menu-item-url'       => isset($item['url']) ? esc_url_raw($item['url']) : $current['url'],
                'menu-item-type'      => $current['type'],
                'menu-item-object'    => $current['object'],
                'menu-item-object-id' => $current['object_id'],
                'menu-item-parent-id' => (int) ($item['parent'] ?? $current['parent']),
                'menu-item-position'  => (int) ($item['position'] ?? $current['position']),
                'menu-item-target'    => $current['target'],
                'menu-item-classes'   => $current['classes'],
                'menu-item-status'    => 'publish',
            ];

            if (!empty($item['object_id'])) {
                $object                      = $item['object'] ?? 'page';
                $args['menu-item-object-id'] = (int) $item['object_id'];
                $args['menu-item-object']    = $object;
                $args['menu-item-type']      = taxonomy_exists($object) ? 'taxonomy' : 'post_type';
            } elseif (isset($item['url'])) {
                $args['menu-item-type']      = 'custom';
                $args['menu-item-object']    = 'custom';
                $args['menu-item-object-id'] = 0;
            }

            $result = wp_update_nav_menu_item($menu->term_id, $id, $args);

            if (is_wp_error($result)) {
                return $result;
            }
        }

        return ['menu_id' => $menu->term_id, 'items' => self::items($menu->term_id), '_summary' => sprintf('Changed menu "%s"', $menu->name)];
    }

    private static function items(int $menuId): array
    {
        $items = wp_get_nav_menu_items($menuId, ['post_status' => 'any']) ?: [];

        return array_map(static fn ($item) => [
            'id'        => (int) $item->ID,
            'title'     => $item->title,
            'url'       => $item->url,
            'type'      => $item->type,
            'object'    => $item->object,
            'object_id' => (int) $item->object_id,
            'parent'    => (int) $item->menu_item_parent,
            'position'  => (int) $item->menu_order,
            'target'    => $item->target,
            'classes'   => implode(' ', array_filter((array) $item->classes)),
        ], $items);
    }
}
