<?php

namespace NomiMCP\Themes;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Astra, to read: the colour palettes and single page headers.
 * Its public helpers can be used by add-ons.
 */
final class AstraTools
{
    public const OPTION = 'astra-settings';

    /**
 * The saved palettes (Astra offers four) and which one is in use; the one in use is copied into astra-settings for the CSS.
*/
    public const PALETTES = 'astra-color-palettes';

    private const PALETTE_NAMES = ['palette_1' => 'Default', 'palette_2' => 'Style 2', 'palette_3' => 'Style 3', 'palette_4' => 'Dark'];

    public static function tools(): array
    {
        return [
            [
                'name'        => 'astra_get_color_palette',
                'label'       => 'Get Astra colour palette',
                'description' => 'Read Astra\'s global colour palette in use: each colour with its position and the CSS variable to use in blocks. Also lists the saved palettes (Astra keeps four, such as Default and Dark) with their colours, which one is in use, and the ready-made presets.',
                'group'       => 'Astra',
                'risk'        => 'read',
                'cap'         => 'edit_theme_options',
                'input'       => [],
                'required'    => [],
                'handler'     => [self::class, 'getPalette'],
            ],
            [
                'name'        => 'astra_get_page_header',
                'label'       => 'Get Astra page header',
                'description' => 'Read one page header of Astra Pro\'s Page Headers module: its layout and design settings and where it shows.',
                'group'       => 'Astra',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['header_id' => ['type' => 'integer']],
                'required'    => ['header_id'],
                'handler'     => [self::class, 'getHeader'],
            ],
        ];
    }

    public static function getHeader(array $in)
    {
        $post = get_post((int) ($in['header_id'] ?? 0));

        if (!$post || $post->post_type !== 'astra_adv_header' || $post->post_status === 'trash') {
            return new WP_Error('nomimcp_not_found', __('Page header not found. Use astra_list_page_headers to see them.', 'nomimcp'));
        }

        $meta = static fn ($key) => get_post_meta($post->ID, 'ast-advanced-headers-' . $key, true);

        return ['header_id' => $post->ID, 'title' => $post->post_title, 'status' => $post->post_status, 'layout' => $meta('layout') ?: (object) [], 'design' => $meta('design') ?: (object) [], 'location' => $meta('location') ?: (object) [], 'exclusion' => $meta('exclusion') ?: (object) [], 'users' => $meta('users') ?: (object) []];
    }

    // Colour palettes.

    public static function getPalette(): array
    {
        $data    = self::palettes();
        $current = (string) ($data['currentPalette'] ?? 'palette_1');
        $names   = (array) ($data['presetNames'] ?? []);
        $live    = [];
        $saved   = [];

        foreach (self::livePalette() as $i => $color) {
            // Astra counts its CSS variables from 0.
            $live[] = ['position' => $i + 1, 'color' => $color, 'css' => sprintf('var(--ast-global-color-%d)', $i)];
        }

        foreach ((array) ($data['palettes'] ?? []) as $id => $colors) {
            $saved[] = ['palette_id' => (string) $id, 'name' => (string) ($names[$id] ?? (self::PALETTE_NAMES[$id] ?? $id)), 'in_use' => (string) $id === $current, 'colors' => array_values(array_map('strval', (array) $colors))];
        }

        return [
            'palette'        => $live,
            'palette_in_use' => $current,
            'palettes'       => $saved,
            'presets'        => \function_exists('astra_get_palette_presets') ? array_keys((array) astra_get_palette_presets()) : [],
            'note'           => 'Use the CSS variable instead of the fixed colour, so a later palette change reaches what you build. Colours past the ninth are custom colours added in the Customizer.',
        ];
    }

    /**
     * The saved palettes, or Astra's defaults (with the colours in use as the first) when none are saved.
     */
    public static function palettes(): array
    {
        $data = get_option(self::PALETTES, null);

        if (\is_array($data) && \is_array($data['palettes'] ?? null) && $data['palettes']) {
            return $data;
        }

        if (class_exists('\Astra_Global_Palette') && method_exists('\Astra_Global_Palette', 'get_default_color_palette')) {
            try {
                $defaults = (array) \Astra_Global_Palette::get_default_color_palette();
            } catch (\Throwable $e) {
                $defaults = [];
            }

            if (\is_array($defaults['palettes'] ?? null)) {
                return $defaults;
            }
        }

        $live = self::livePalette();

        return $live ? ['currentPalette' => 'palette_1', 'palettes' => ['palette_1' => $live]] : ['currentPalette' => 'palette_1', 'palettes' => []];
    }

    /**
     * @return string[] The colours in use, from 0.
     */
    private static function livePalette(): array
    {
        $palette = self::setting('global-color-palette');

        return array_values(array_map('strval', (array) (\is_array($palette) ? ($palette['palette'] ?? []) : [])));
    }

    // Helpers.

    /**
     * An Astra setting, with Astra's default when Astra is active.
     *
     * @return mixed
     */
    public static function setting(string $name)
    {
        if (\function_exists('astra_get_option')) {
            return astra_get_option($name);
        }

        $settings = (array) get_option(self::OPTION, []);

        return $settings[$name] ?? null;
    }
}
