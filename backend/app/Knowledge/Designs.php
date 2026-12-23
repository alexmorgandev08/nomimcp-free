<?php

namespace NomiMCP\Knowledge;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * Design systems (brand kits): the colours, fonts, spacing and rules an AI app must follow so every
 * page it builds looks like the same site. One design is active at a time.
 *
 * A design is stored as JSON:
 *   colors      [{name, slug, value, use}]      value is a hex colour
 *   fonts       {heading, body}                 CSS font-family values
 *   font_sizes  [{name, slug, value}]
 *   spacing     [{name, slug, value}]
 *   radius      string                          for example "8px"
 *   buttons     {background, text, radius}      colour slugs or hex
 *   rules       string                          free-text rules: tone, layout, do and don't
 */
final class Designs
{
    private const ACTIVE_OPTION = 'nomimcp_active_design';

    public static function activeId(): int
    {
        $id = (int) get_option(self::ACTIVE_OPTION, 0);

        return $id && get_post_status($id) === 'publish' ? $id : 0;
    }

    public static function activate(int $id): void
    {
        update_option(self::ACTIVE_OPTION, $id, false);
    }

    public static function read(int $id): array
    {
        $post = get_post($id);
        $data = $post ? json_decode($post->post_content, true) : null;

        return ['id' => $id, 'name' => $post ? $post->post_title : '', 'active' => $id === self::activeId()] + self::clean(\is_array($data) ? $data : []);
    }

    /**
     * Keep only what a design may contain, in a predictable shape.
     */
    public static function clean(array $data): array
    {
        $list = static function ($items, array $keys): array {
            $out = [];

            foreach ((array) $items as $item) {
                if (!\is_array($item) || empty($item['value'])) {
                    continue;
                }

                $row         = array_map('sanitize_text_field', array_intersect_key($item, array_flip($keys)));
                $row['slug'] = sanitize_title($row['slug'] ?? ($row['name'] ?? ''));

                if ($row['slug'] !== '') {
                    $out[] = $row;
                }
            }

            return $out;
        };

        return [
            'colors'     => $list($data['colors'] ?? [], ['name', 'slug', 'value', 'use']),
            'fonts'      => array_map('sanitize_text_field', array_intersect_key((array) ($data['fonts'] ?? []), array_flip(['heading', 'body']))),
            'font_sizes' => $list($data['font_sizes'] ?? [], ['name', 'slug', 'value']),
            'spacing'    => $list($data['spacing'] ?? [], ['name', 'slug', 'value']),
            'radius'     => sanitize_text_field((string) ($data['radius'] ?? '')),
            'buttons'    => array_map('sanitize_text_field', array_intersect_key((array) ($data['buttons'] ?? []), array_flip(['background', 'text', 'radius']))),
            'rules'      => sanitize_textarea_field((string) ($data['rules'] ?? '')),
        ];
    }

    /**
     * Problems in a design that would lead to bad pages: invalid colours, unreadable text, missing basics.
     *
     * @return array<int,array{level:string,message:string}>
     */
    public static function check(array $design): array
    {
        $issues = [];
        $colors = [];

        foreach ($design['colors'] as $color) {
            if (!preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color['value'])) {
                $issues[] = ['level' => 'error', 'message' => sprintf('Colour "%s" has the value "%s", which is not a hex colour like #0F766E.', $color['name'] ?? $color['slug'], $color['value'])];
                continue;
            }

            $colors[$color['slug']] = $color['value'];
        }

        if (!$colors) {
            $issues[] = ['level' => 'error', 'message' => 'The design has no colours.'];
        }

        if (empty($design['fonts']['body'])) {
            $issues[] = ['level' => 'warning', 'message' => 'No body font is set.'];
        }

        $resolve = static fn ($value) => $colors[$value] ?? (preg_match('/^#[0-9a-f]{3,8}$/i', (string) $value) ? $value : null);
        $pairs   = [];

        if (!empty($design['buttons']['background']) && !empty($design['buttons']['text'])) {
            $pairs['Button text on button background'] = [$resolve($design['buttons']['text']), $resolve($design['buttons']['background'])];
        }

        foreach ([['text', 'background'], ['contrast', 'base'], ['foreground', 'background']] as [$fg, $bg]) {
            if (isset($colors[$fg], $colors[$bg])) {
                $pairs[ucfirst($fg) . ' on ' . $bg] = [$colors[$fg], $colors[$bg]];
            }
        }

        foreach ($pairs as $label => [$fg, $bg]) {
            if (!$fg || !$bg) {
                $issues[] = ['level' => 'warning', 'message' => $label . ': one of the colours is not in the palette.'];
                continue;
            }

            $ratio = self::contrast($fg, $bg);

            if ($ratio < 4.5) {
                $issues[] = ['level' => $ratio < 3 ? 'error' : 'warning', 'message' => sprintf('%s has a contrast of %.1f:1. Text needs at least 4.5:1 to be readable.', $label, $ratio)];
            }
        }

        return $issues;
    }

    /** Stock colours AI tools reach for when no palette was followed. */
    private const STOCK_PURPLES = ['#8b5cf6', '#7c3aed', '#6d28d9', '#6366f1', '#4f46e5', '#a855f7', '#9333ea'];

    /** Placeholder and filler copy that should not reach a published page. */
    private const FILLER = [
        'error'   => ['lorem ipsum', 'dolor sit amet', 'your text here', 'insert text here', 'placeholder text'],
        'warning' => ['welcome to our website', "in today's fast-paced", 'in today’s fast-paced', 'unlock the power', 'unleash the power', 'elevate your', 'take your business to the next level', 'cutting-edge solutions', 'seamless experience', 'look no further', 'we are passionate about'],
    ];

    private const GENERIC_FONTS = ['inherit', 'initial', 'unset', 'revert', 'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-sans-serif', 'ui-serif', 'ui-monospace', 'ui-rounded', '-apple-system', 'blinkmacsystemfont', 'emoji', 'math'];

    /**
     * Check a page that is about to be published (its HTML and CSS, or only its text) against a design.
     *
     * Only what can be checked by reading the markup is checked. Layout, tone and the design's
     * free-text rules are returned as "not_checked", for the AI app to go through itself.
     *
     * @return array{ok:bool,violations:array<int,array{rule:string,level:string,message:string,evidence:string}>,checked:string[],not_checked:string[]}
     */
    public static function preflight(array $design, string $output): array
    {
        $violations = [];
        $add        = static function (string $rule, string $level, string $message, string $evidence) use (&$violations): void {
            // One finding per rule and piece of evidence, and never an endless list.
            $key = $rule . '|' . strtolower($evidence);

            if (!isset($violations[$key]) && \count($violations) < 60) {
                $violations[$key] = ['rule' => $rule, 'level' => $level, 'message' => $message, 'evidence' => mb_substr($evidence, 0, 160)];
            }
        };

        $normalize = static function (string $hex): string {
            $hex = strtolower(ltrim($hex, '#'));
            $hex = \strlen($hex) <= 4 ? implode('', array_map(static fn ($c) => $c . $c, str_split(substr($hex, 0, 3)))) : substr($hex, 0, 6);

            return '#' . $hex;
        };

        $palette = [];

        foreach ($design['colors'] ?? [] as $color) {
            if (preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', (string) $color['value'])) {
                $palette[$normalize($color['value'])] = $color['name'] ?? $color['slug'];
            }
        }

        // Colours. Hex values inside the markup and styles; entities such as &#8211; are not colours.
        preg_match_all('/(?<![&\w])#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b/i', $output, $found);

        foreach (array_unique($found[0]) as $raw) {
            $hex = $normalize($raw);

            if (isset($palette[$hex])) {
                continue;
            }

            if (\in_array($hex, self::STOCK_PURPLES, true)) {
                $add('stock_purple', 'warning', 'This purple is a stock colour of AI-made pages and is not in the design. Use a colour from the palette.', $raw);
            } elseif ($palette && !\in_array($hex, ['#ffffff', '#000000'], true)) {
                $add('off_palette_color', 'warning', 'This colour is not in the design\'s palette. Use a palette colour, or add it to the design first.', $raw);
            }
        }

        // Fonts: every family named in a font-family declaration must come from the design.
        $allowed = [];

        foreach ((array) ($design['fonts'] ?? []) as $stack) {
            foreach (explode(',', (string) $stack) as $family) {
                $allowed[] = strtolower(trim($family, " \t\n\r\"'"));
            }
        }

        if (preg_match_all('/font-family\s*:\s*([^;}"<]+)/i', $output, $stacks)) {
            foreach ($stacks[1] as $stack) {
                foreach (explode(',', $stack) as $family) {
                    $name = strtolower(trim(html_entity_decode($family, ENT_QUOTES), " \t\n\r\"'!"));
                    $name = trim((string) preg_replace('/\s*!important$/', '', $name));

                    if ($name === '' || \in_array($name, self::GENERIC_FONTS, true) || strpos($name, 'var(') === 0 || \in_array($name, $allowed, true)) {
                        continue;
                    }

                    if (array_filter($allowed)) {
                        $add('off_design_font', 'warning', 'This font is not one of the design\'s fonts. Use the heading or body font.', $name);
                    } elseif ($name === 'inter') {
                        $add('default_font', 'warning', 'Inter is the default font of AI-made pages. Choose the site\'s own font, or set fonts in the design.', $name);
                    }
                }
            }
        }

        // Readable text: a text colour and a background set together in one style attribute or rule.
        if (preg_match_all('/(?:style\s*=\s*"([^"]*)"|\{([^{}]*)\})/i', $output, $blocks)) {
            foreach (array_merge($blocks[1], $blocks[2]) as $block) {
                if (!preg_match('/(?<![-\w])color\s*:\s*(#[0-9a-f]{3,8})\b/i', $block, $fg) || !preg_match('/background(?:-color)?\s*:\s*(#[0-9a-f]{3,8})\b/i', $block, $bg)) {
                    continue;
                }

                $ratio = self::contrast($normalize($fg[1]), $normalize($bg[1]));

                if ($ratio < 4.5) {
                    $add('low_contrast', $ratio < 3 ? 'error' : 'warning', sprintf('Text %s on %s has a contrast of %.1f:1. Text needs at least 4.5:1 to be readable.', $fg[1], $bg[1], $ratio), trim($block));
                }
            }
        }

        // Text people will read: tags, styles and scripts removed.
        $text  = (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $output);
        $text  = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lower = strtolower($text);

        foreach (self::FILLER as $level => $phrases) {
            foreach ($phrases as $phrase) {
                if (strpos($lower, $phrase) !== false) {
                    $add($level === 'error' ? 'placeholder_text' : 'filler_copy', $level, $level === 'error' ? 'Placeholder text is still on the page. Replace it with real content.' : 'This phrase is filler that says nothing about this site. Say something specific instead.', $phrase);
                }
            }
        }

        if (preg_match('/[^.!?\n]{0,40}—[^.!?\n]{0,40}/u', $text, $dash)) {
            $add('em_dash', 'warning', sprintf('The text uses em dashes (%d). They read as machine-written; use a comma, a colon or two sentences.', substr_count($text, '—')), trim($dash[0]));
        }

        if (preg_match('/<img\b(?![^>]*\balt\s*=)[^>]*>/i', $output, $image)) {
            $add('image_without_alt', 'warning', 'An image has no alt text.', $image[0]);
        }

        if (preg_match_all('/<h1\b/i', $output) > 1) {
            $add('several_h1', 'warning', 'The page has more than one H1. Keep one, and make the others H2.', 'h1 × ' . preg_match_all('/<h1\b/i', $output));
        }

        $violations = array_values($violations);

        return [
            'ok'          => !array_filter($violations, static fn ($violation) => $violation['level'] === 'error'),
            'violations'  => $violations,
            'checked'     => ['colours against the palette', 'fonts against the design', 'text contrast where both colours are set together', 'placeholder and filler text', 'em dashes', 'image alt text', 'number of H1 headings'],
            'not_checked' => ['layout and spacing', 'tone of voice', 'the design\'s rules in plain language (returned as "rules": go through them yourself)', 'colours and fonts that come from classes or the theme'],
        ];
    }

    /**
     * Put the design's palette, font sizes and fonts into the theme's global styles, so blocks can use them by name.
     *
     * @return array|WP_Error The "settings" part of theme.json to merge.
     */
    public static function themeSettings(array $design)
    {
        if (!wp_theme_has_theme_json()) {
            return new WP_Error('nomimcp_no_theme_json', __('The active theme does not support global styles, so the design cannot be applied to it.', 'nomimcp'));
        }

        $settings = [];

        if ($design['colors']) {
            $settings['color']['palette'] = array_map(static fn ($c) => ['slug' => $c['slug'], 'name' => $c['name'] ?? $c['slug'], 'color' => $c['value']], $design['colors']);
        }

        if ($design['font_sizes']) {
            $settings['typography']['fontSizes'] = array_map(static fn ($s) => ['slug' => $s['slug'], 'name' => $s['name'] ?? $s['slug'], 'size' => $s['value']], $design['font_sizes']);
        }

        $families = [];

        foreach ($design['fonts'] as $role => $family) {
            if ($family !== '') {
                $families[] = ['slug' => $role, 'name' => ucfirst($role), 'fontFamily' => $family];
            }
        }

        if ($families) {
            $settings['typography']['fontFamilies'] = $families;
        }

        return $settings;
    }

    private static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');

        if (\strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $channels = array_map(static function ($part) {
            $v = hexdec($part) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 0, 6), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
