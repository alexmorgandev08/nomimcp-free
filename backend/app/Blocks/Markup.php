<?php

namespace NomiMCP\Blocks;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Block_Supports;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_Error;

/**
 * Builds blocks on the server that the block editor accepts as valid.
 *
 * The editor saves most blocks through JavaScript, and rejects a block whose stored HTML differs from
 * what that JavaScript would produce. This class knows the saved HTML of the common core blocks and
 * takes colours, spacing, typography, alignment and anchors from WordPress's own block-supports
 * code, so its output follows the WordPress version of the site.
 *
 * Three kinds of block can be built:
 *  - blocks listed in WRITERS, with HTML generated here;
 *  - dynamic blocks (rendered by PHP on each page view), which store attributes only;
 *  - simple wrappers around inner blocks, listed in WRAPPERS.
 * Any other block can be inserted as ready-made block markup, which is not checked.
 *
 * A block is described by: name, attributes (optional), inner (optional list of blocks).
 */
final class Markup
{
    /** Core blocks saved as inner blocks only, with no HTML of their own. */
    private const INNER_ONLY = [
        'core/navigation', 'core/navigation-link', 'core/navigation-submenu', 'core/home-link', 'core/post-template',
        'core/query-pagination', 'core/query-no-results', 'core/comment-template', 'core/comments-pagination', 'core/term-template',
    ];

    /**
     * Core blocks that store attributes only and are drawn by PHP on each page view.
     *
     * WordPress cannot tell this from the server: several blocks that save their own HTML (cover,
     * image, gallery) also have a PHP render step. This list was read from the block editor itself.
     * A core block that is in none of the lists is treated as saving its own HTML, the safe choice.
     */
    private const CORE_DYNAMIC = [
        'archives', 'avatar', 'block', 'breadcrumbs', 'calendar', 'categories', 'comment-author-name', 'comment-content',
        'comment-date', 'comment-edit-link', 'comment-reply-link', 'comments-pagination-next', 'comments-pagination-numbers',
        'comments-pagination-previous', 'comments-title', 'footnotes', 'icon', 'latest-comments', 'latest-posts', 'legacy-widget',
        'loginout', 'navigation-overlay-close', 'page-list', 'page-list-item', 'pattern', 'playlist-track', 'post-author',
        'post-author-biography', 'post-author-name', 'post-comments-count', 'post-comments-form', 'post-comments-link',
        'post-content', 'post-date', 'post-excerpt', 'post-featured-image', 'post-navigation-link', 'post-terms',
        'post-time-to-read', 'post-title', 'query-pagination-next', 'query-pagination-numbers', 'query-pagination-previous',
        'query-title', 'query-total', 'read-more', 'rss', 'search', 'site-logo', 'site-tagline', 'site-title', 'social-link',
        'tag-cloud', 'template-part', 'term-count', 'term-description', 'term-name',
    ];

    /** Core blocks saved as one element around their inner blocks. */
    private const WRAPPERS = [
        'core/group'        => 'div',
        'core/columns'      => 'div',
        'core/column'       => 'div',
        'core/buttons'      => 'div',
        'core/query'        => 'div',
        'core/comments'     => 'div',
        'core/terms-query'  => 'div',
        'core/social-links' => 'ul',
    ];

    private const WRITERS = [
        'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/image', 'core/button',
        'core/separator', 'core/spacer', 'core/code', 'core/preformatted', 'core/verse', 'core/pullquote', 'core/details',
        'core/table', 'core/html', 'core/shortcode', 'core/more', 'core/nextpage', 'core/embed',
    ];

    /** Attributes every block accepts, whatever its own schema says. */
    private const COMMON_ATTRIBUTES = ['lock', 'metadata', 'className', 'anchor'];

    private const MAX_DEPTH = 12;

    /**
     * How a block type can be written: "html" (generated here), "dynamic", "wrapper" or "markup"
     * (only as ready-made markup).
     */
    public static function mode(string $name): string
    {
        if (\in_array($name, self::WRITERS, true)) {
            return 'html';
        }

        if (isset(self::WRAPPERS[$name])) {
            return 'wrapper';
        }

        if (\in_array($name, self::INNER_ONLY, true)) {
            return 'dynamic';
        }

        if (strpos($name, 'core/') === 0) {
            return \in_array(substr($name, 5), self::CORE_DYNAMIC, true) ? 'dynamic' : 'markup';
        }

        // Blocks of other plugins: one that PHP renders almost always stores attributes only.
        $type = WP_Block_Type_Registry::get_instance()->get_registered($name);

        return $type && $type->is_dynamic() ? 'dynamic' : 'markup';
    }

    /**
     * Turn block descriptions into parsed-block arrays, ready for serialize_block().
     *
     * @param array[] $specs
     *
     * @return array[]|WP_Error
     */
    public static function buildAll(array $specs, int $depth = 0)
    {
        if ($depth > self::MAX_DEPTH) {
            return new WP_Error('nomimcp_block_depth', __('Blocks are nested too deeply.', 'nomimcp'));
        }

        $blocks = [];

        foreach ($specs as $index => $spec) {
            $spec = (array) $spec;

            if (isset($spec['markup'])) {
                $parsed = self::fromMarkup((string) $spec['markup']);

                if (is_wp_error($parsed)) {
                    return $parsed;
                }

                array_push($blocks, ...$parsed);
                continue;
            }

            $block = self::build($spec, $depth);

            if (is_wp_error($block)) {
                /* translators: 1: position, 2: block name, 3: reason */
                return new WP_Error($block->get_error_code(), sprintf(__('Block %1$d (%2$s): %3$s', 'nomimcp'), $index + 1, $spec['name'] ?? '?', $block->get_error_message()));
            }

            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * Build a block again from its full attributes, keeping the inner blocks it already has.
     *
     * @param array[] $innerBlocks Parsed inner blocks.
     *
     * @return array|WP_Error
     */
    public static function rebuild(string $name, array $attributes, array $innerBlocks)
    {
        return self::assemble($name, $attributes, $innerBlocks);
    }

    /**
     * Put a block's inner blocks back between its opening and closing HTML.
     *
     * @return array|WP_Error
     */
    public static function withInner(array $block, array $innerBlocks)
    {
        $content = $block['innerContent'] ?? [];
        $lead    = \is_string($content[0] ?? null) ? $content[0] : '';
        $tail    = \count($content) > 1 && \is_string(end($content)) ? end($content) : '';
        $hadSlot = \in_array(null, $content, true);

        if (!$hadSlot && $innerBlocks) {
            if (self::mode($block['blockName']) === 'markup') {
                /* translators: %s: block name */
                return new WP_Error('nomimcp_block_slot', sprintf(__('%s has no inner blocks yet, and this block type cannot be rebuilt on the server, so nothing can be placed inside it.', 'nomimcp'), $block['blockName']));
            }

            return self::assemble($block['blockName'], Reader::attributes($block), $innerBlocks);
        }

        $block['innerBlocks']  = array_values($innerBlocks);
        $block['innerContent'] = self::interleave($lead === '' ? "\n" : $lead, \count($innerBlocks), $tail === '' ? "\n" : $tail);
        $block['innerHTML']    = $lead . $tail;

        return $block;
    }

    /**
     * @return array|WP_Error
     */
    private static function build(array $spec, int $depth)
    {
        $name = (string) ($spec['name'] ?? '');

        if ($name === '') {
            return new WP_Error('nomimcp_block_name', __('Each block needs a "name", for example "core/paragraph".', 'nomimcp'));
        }

        if (strpos($name, '/') === false) {
            $name = 'core/' . $name;
        }

        $inner = self::buildAll((array) ($spec['inner'] ?? []), $depth + 1);

        if (is_wp_error($inner)) {
            return $inner;
        }

        $attributes = (array) ($spec['attributes'] ?? []);
        $css        = self::refuseCustomCss($attributes);

        return $css ?? self::assemble($name, $attributes, $inner);
    }

    /**
     * Custom CSS on a block ("style.css") is for people only. WordPress would drop it on save; saying so is clearer.
     */
    public static function refuseCustomCss(array $attributes): ?WP_Error
    {
        $style = $attributes['style'] ?? null;

        return \is_array($style) && wp_strip_custom_css_from_style_array($style) !== $style
            ? new WP_Error('nomimcp_custom_css', __('AI apps cannot add custom CSS. Use the style options of the block instead, such as color, spacing or typography.', 'nomimcp'))
            : null;
    }

    /**
     * @return array|WP_Error
     */
    private static function assemble(string $name, array $attrs, array $inner)
    {
        $type = WP_Block_Type_Registry::get_instance()->get_registered($name);

        if (!$type) {
            /* translators: %s: block name */
            return new WP_Error('nomimcp_block_unknown', sprintf(__('%s is not a block type on this site. Use list_block_types to see what is available.', 'nomimcp'), $name));
        }

        $mode = self::mode($name);

        if ($mode === 'markup') {
            return new WP_Error('nomimcp_block_markup', __('this block saves its own HTML, which cannot be generated on the server. Insert it as ready-made block markup with "markup", or use a pattern that contains it.', 'nomimcp'));
        }

        $attrs   = self::normalize($type, $attrs);
        $unknown = array_diff(array_keys($attrs), array_keys((array) $type->attributes), self::COMMON_ATTRIBUTES);

        if ($unknown) {
            /* translators: 1: attribute names, 2: valid attribute names */
            return new WP_Error('nomimcp_block_attribute', sprintf(__('unknown attribute %1$s. Valid attributes: %2$s.', 'nomimcp'), implode(', ', $unknown), implode(', ', array_keys((array) $type->attributes))));
        }

        $block = ['blockName' => $name, 'attrs' => self::commentAttributes($type, $attrs), 'innerBlocks' => array_values($inner)];

        if ($mode === 'dynamic') {
            $block['innerContent'] = $inner ? self::interleave("\n", \count($inner), "\n") : [];
            $block['innerHTML']    = $inner ? "\n\n" : '';

            return $block;
        }

        $full = $attrs + self::defaults($type);

        if ($mode === 'wrapper') {
            $tag   = $name === 'core/group' ? preg_replace('/[^a-z0-9]/', '', strtolower((string) ($full['tagName'] ?? 'div'))) ?: 'div' : self::WRAPPERS[$name];
            $parts = ['<' . $tag . self::wrapper($name, $attrs, self::wrapperClasses($name, $full), self::wrapperStyles($name, $full)) . '>', '</' . $tag . '>'];
        } else {
            $parts = self::write($name, $full, $attrs);

            if (is_wp_error($parts)) {
                return $parts;
            }
        }

        if (\is_string($parts)) {
            if ($inner) {
                return new WP_Error('nomimcp_block_inner', __('this block cannot contain other blocks.', 'nomimcp'));
            }

            $block['innerHTML']    = $parts === '' ? '' : "\n" . $parts . "\n";
            $block['innerContent'] = $parts === '' ? [] : [$block['innerHTML']];

            return $block;
        }

        [$open, $close] = $parts;

        $block['innerContent'] = $inner ? self::interleave("\n" . $open, \count($inner), $close . "\n") : ["\n" . $open . $close . "\n"];
        $block['innerHTML']    = "\n" . $open . $close . "\n";

        return $block;
    }

    /**
     * HTML of a block: a string for a block without inner blocks, or [opening, closing] around them.
     *
     * @param array $a   Attributes with defaults filled in.
     * @param array $set Attributes as given, for block supports.
     *
     * @return string|string[]|WP_Error
     */
    private static function write(string $name, array $a, array $set)
    {
        switch ($name) {
            case 'core/paragraph':
                // "align" is text alignment only where the block has no block-alignment support (older WordPress).
                $native  = empty(WP_Block_Type_Registry::get_instance()->get_registered($name)->supports['align']);
                $classes = array_filter([!empty($a['dropCap']) ? 'has-drop-cap' : '', $native ? self::textAlignClass($a, 'align') : '']);
                $extra   = !empty($a['direction']) ? ' dir="' . esc_attr($a['direction']) . '"' : '';

                return '<p' . self::wrapper($name, $set, $classes) . $extra . '>' . self::rich($a, 'content') . '</p>';

            case 'core/heading':
                $level = min(6, max(1, (int) ($a['level'] ?? 2)));

                return "<h{$level}" . self::wrapper($name, $set, [self::textAlignClass($a, 'textAlign')]) . '>' . self::rich($a, 'content') . "</h{$level}>";

            case 'core/list':
                $tag   = !empty($a['ordered']) ? 'ol' : 'ul';
                $extra = (!empty($a['reversed']) ? ' reversed' : '') . (isset($a['start']) ? ' start="' . (int) $a['start'] . '"' : '');
                $style = !empty($a['ordered']) && !empty($a['type']) ? ['list-style-type:' . preg_replace('/[^a-z\-]/', '', strtolower($a['type']))] : [];

                return ["<{$tag}" . $extra . self::wrapper($name, $set, [], $style) . '>', "</{$tag}>"];

            case 'core/list-item':
                return ['<li' . self::wrapper($name, $set) . '>' . self::rich($a, 'content'), '</li>'];

            case 'core/quote':
                $cite = self::rich($a, 'citation');

                return ['<blockquote' . self::wrapper($name, $set, [self::textAlignClass($a, 'textAlign')]) . '>', ($cite !== '' ? '<cite>' . $cite . '</cite>' : '') . '</blockquote>'];

            case 'core/image':
                return self::image($a, $set);

            case 'core/button':
                return self::button($a, $set);

            case 'core/separator':
                $color   = $a['backgroundColor'] ?? '';
                $custom  = $a['style']['color']['background'] ?? '';
                $classes = [($a['opacity'] ?? 'alpha-channel') === 'css' ? 'has-css-opacity' : 'has-alpha-channel-opacity'];
                $styles  = [];

                if ($color !== '') {
                    $slug    = _wp_to_kebab_case($color);
                    $classes = array_merge(['has-text-color', "has-{$slug}-color"], $classes, ["has-{$slug}-background-color", 'has-background']);
                } elseif ($custom !== '') {
                    $classes = array_merge(['has-text-color'], $classes, ['has-background']);
                    $styles  = ['background-color:' . $custom, 'color:' . $custom];
                }

                return '<hr' . self::wrapper($name, $set, $classes, $styles) . '/>';

            case 'core/spacer':
                $styles = ['height:' . self::cssValue($a['height'] ?? '100px')];

                if (!empty($a['width'])) {
                    $styles[] = 'width:' . self::cssValue($a['width']);
                }

                return '<div' . self::wrapper($name, $set, [], $styles) . ' aria-hidden="true"></div>';

            case 'core/code':
                return '<pre' . self::wrapper($name, $set) . '><code>' . self::rich($a, 'content') . '</code></pre>';

            case 'core/preformatted':
            case 'core/verse':
                return '<pre' . self::wrapper($name, $set, [self::textAlignClass($a, 'textAlign')]) . '>' . self::rich($a, 'content') . '</pre>';

            case 'core/pullquote':
                $cite = self::rich($a, 'citation');

                return '<figure' . self::wrapper($name, $set, [self::textAlignClass($a, 'textAlign')]) . '><blockquote><p>' . self::rich($a, 'value') . '</p>' . ($cite !== '' ? '<cite>' . $cite . '</cite>' : '') . '</blockquote></figure>';

            case 'core/details':
                $extra = (!empty($a['name']) ? ' name="' . esc_attr($a['name']) . '"' : '') . (!empty($a['showContent']) ? ' open' : '');

                return ['<details' . self::wrapper($name, $set) . $extra . '><summary>' . self::rich($a, 'summary') . '</summary>', '</details>'];

            case 'core/table':
                return self::table($a, $set);

            case 'core/html':
                return (string) ($a['content'] ?? '');

            case 'core/shortcode':
                return (string) ($a['text'] ?? '');

            case 'core/more':
                $text = trim((string) ($a['customText'] ?? ''));

                return '<!--more' . ($text !== '' ? ' ' . str_replace('--', '', $text) : '') . '-->' . (!empty($a['noTeaser']) ? "\n<!--noteaser-->" : '');

            case 'core/nextpage':
                return '<!--nextpage-->';

            case 'core/embed':
                if (empty($a['url'])) {
                    return new WP_Error('nomimcp_block_required', __('an embed needs a "url".', 'nomimcp'));
                }

                $slug    = sanitize_html_class((string) ($a['providerNameSlug'] ?? ''));
                $classes = array_filter([!empty($a['type']) ? 'is-type-' . sanitize_html_class($a['type']) : '', $slug ? "is-provider-{$slug}" : '', $slug ? "wp-block-embed-{$slug}" : '']);
                $caption = self::rich($a, 'caption');

                return '<figure' . self::wrapper($name, $set, $classes) . '><div class="wp-block-embed__wrapper">' . "\n" . esc_url($a['url']) . "\n" . '</div>'
                    . ($caption !== '' ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '') . '</figure>';
        }

        return new WP_Error('nomimcp_block_markup', __('this block cannot be generated on the server.', 'nomimcp'));
    }

    /**
     * @return string|WP_Error
     */
    private static function image(array $a, array $set)
    {
        if (empty($a['url'])) {
            return new WP_Error('nomimcp_block_required', __('an image needs a "url". Upload the file with upload_media first and use the URL and ID it returns.', 'nomimcp'));
        }

        $resized  = !empty($a['width']) || !empty($a['height']);
        $bordered = !empty($a['borderColor']) || !empty($a['style']['border']);
        $classes  = array_filter([!empty($a['sizeSlug']) ? 'size-' . sanitize_html_class($a['sizeSlug']) : '', $resized ? 'is-resized' : '', $bordered ? 'has-custom-border' : '']);
        $imgStyle = array_filter([
            !empty($a['aspectRatio']) ? 'aspect-ratio:' . self::cssValue($a['aspectRatio']) : '',
            !empty($a['scale']) ? 'object-fit:' . self::cssValue($a['scale']) : '',
            !empty($a['width']) ? 'width:' . self::cssValue($a['width']) : '',
            !empty($a['height']) ? 'height:' . self::cssValue($a['height']) : '',
        ]);

        // Border and shadow are applied to the <img>, not to the figure.
        $inner    = self::innerSupports($a, ['border', 'shadow']);
        $imgClass = trim((!empty($a['id']) ? 'wp-image-' . (int) $a['id'] . ' ' : '') . $inner['class']);
        $imgStyle = implode(';', array_filter(array_merge([$inner['style']], $imgStyle)));

        $img = '<img src="' . esc_url($a['url']) . '" alt="' . esc_attr((string) ($a['alt'] ?? '')) . '"'
            . ($imgClass !== '' ? ' class="' . esc_attr($imgClass) . '"' : '')
            . ($imgStyle !== '' ? ' style="' . esc_attr($imgStyle) . '"' : '')
            . (!empty($a['title']) ? ' title="' . esc_attr($a['title']) . '"' : '') . '/>';

        if (!empty($a['href'])) {
            $img = '<a' . (!empty($a['linkClass']) ? ' class="' . esc_attr($a['linkClass']) . '"' : '') . ' href="' . esc_url($a['href']) . '"'
                . (!empty($a['linkTarget']) ? ' target="' . esc_attr($a['linkTarget']) . '"' : '')
                . (!empty($a['rel']) ? ' rel="' . esc_attr($a['rel']) . '"' : '') . '>' . $img . '</a>';
        }

        $caption = self::rich($a, 'caption');

        return '<figure' . self::wrapper('core/image', $set, $classes) . '>' . $img . ($caption !== '' ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '') . '</figure>';
    }

    private static function button(array $a, array $set): string
    {
        // Colours, border, padding and typography sit on the link; the outer <div> carries width and custom classes.
        $inner   = self::innerSupports($a, ['color', 'border', 'spacing', 'typography', 'shadow']);
        $classes = trim('wp-block-button__link ' . $inner['class'] . ' wp-element-button');
        $tag     = ($a['tagName'] ?? 'a') === 'button' ? 'button' : 'a';
        $link    = "<{$tag} class=\"" . esc_attr($classes) . '"';

        if ($tag === 'a') {
            $link .= (!empty($a['url']) ? ' href="' . esc_url($a['url']) . '"' : '');
        } else {
            $link .= ' type="' . esc_attr($a['type'] ?? 'button') . '"';
        }

        $link .= (!empty($a['title']) ? ' title="' . esc_attr($a['title']) . '"' : '')
            . ($inner['style'] !== '' ? ' style="' . esc_attr($inner['style']) . '"' : '');

        if ($tag === 'a') {
            $link .= (!empty($a['linkTarget']) ? ' target="' . esc_attr($a['linkTarget']) . '"' : '') . (!empty($a['rel']) ? ' rel="' . esc_attr($a['rel']) . '"' : '');
        }

        $outer = [];

        if (!empty($a['width']) && is_numeric($a['width'])) {
            $outer = ['has-custom-width', 'wp-block-button__width-' . (int) $a['width']];
        }

        return '<div' . self::wrapper('core/button', $set, $outer) . '>' . $link . '>' . self::rich($a, 'text') . "</{$tag}></div>";
    }

    /**
     * @return string|WP_Error
     */
    private static function table(array $a, array $set)
    {
        $sections = '';

        foreach (['head' => 'thead', 'body' => 'tbody', 'foot' => 'tfoot'] as $key => $tag) {
            $rows = '';

            foreach ((array) ($a[$key] ?? []) as $row) {
                // A row is either a list of cell texts, or the editor's own shape: cells => [content, tag].
                $cells = isset($row['cells']) ? (array) $row['cells'] : (array) $row;
                $html  = '';

                foreach ($cells as $cell) {
                    $cell    = \is_array($cell) ? $cell : ['content' => (string) $cell];
                    $cellTag = ($cell['tag'] ?? ($key === 'head' ? 'th' : 'td')) === 'th' ? 'th' : 'td';
                    $align   = \in_array($cell['align'] ?? '', ['left', 'center', 'right'], true) ? $cell['align'] : '';
                    $html   .= "<{$cellTag}"
                        . ($align ? ' class="has-text-align-' . $align . '" data-align="' . $align . '"' : '')
                        . (!empty($cell['colspan']) ? ' colspan="' . (int) $cell['colspan'] . '"' : '')
                        . (!empty($cell['rowspan']) ? ' rowspan="' . (int) $cell['rowspan'] . '"' : '')
                        . '>' . wp_kses_post((string) ($cell['content'] ?? '')) . "</{$cellTag}>";
                }

                $rows .= '<tr>' . $html . '</tr>';
            }

            if ($rows !== '') {
                $sections .= "<{$tag}>{$rows}</{$tag}>";
            }
        }

        if ($sections === '') {
            return new WP_Error('nomimcp_block_required', __('a table needs "body": a list of rows, each a list of cell texts.', 'nomimcp'));
        }

        // Colours and border are applied to the <table>, not to the figure.
        $inner   = self::innerSupports($a, ['color', 'border']);
        $classes = trim($inner['class'] . (!empty($a['hasFixedLayout']) ? ' has-fixed-layout' : ''));
        $caption = self::rich($a, 'caption');

        return '<figure' . self::wrapper('core/table', $set) . '><table'
            . ($classes !== '' ? ' class="' . esc_attr($classes) . '"' : '')
            . ($inner['style'] !== '' ? ' style="' . esc_attr($inner['style']) . '"' : '') . '>' . $sections . '</table>'
            . ($caption !== '' ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '') . '</figure>';
    }

    private static function wrapperClasses(string $name, array $a): array
    {
        if ($name === 'core/columns') {
            return array_filter([
                !empty($a['verticalAlignment']) ? 'are-vertically-aligned-' . sanitize_html_class($a['verticalAlignment']) : '',
                ($a['isStackedOnMobile'] ?? true) ? '' : 'is-not-stacked-on-mobile',
            ]);
        }

        if ($name === 'core/column' && !empty($a['verticalAlignment'])) {
            return ['is-vertically-aligned-' . sanitize_html_class($a['verticalAlignment'])];
        }

        return [];
    }

    private static function wrapperStyles(string $name, array $a): array
    {
        if ($name === 'core/column' && !empty($a['width'])) {
            return ['flex-basis:' . self::cssValue(is_numeric($a['width']) ? $a['width'] . '%' : $a['width'])];
        }

        return [];
    }

    /**
     * The class, style and id attributes of a block's outer element, from WordPress's block supports.
     *
     * @param string[] $classes Classes the block adds itself.
     * @param string[] $styles  Inline declarations the block adds itself.
     */
    private static function wrapper(string $name, array $attrs, array $classes = [], array $styles = []): string
    {
        $previous                           = WP_Block_Supports::$block_to_render;
        WP_Block_Supports::$block_to_render = ['blockName' => $name, 'attrs' => $attrs];
        $applied                            = WP_Block_Supports::get_instance()->apply_block_supports();
        WP_Block_Supports::$block_to_render = $previous;

        $class = implode(' ', array_unique(array_filter(array_merge(explode(' ', (string) ($applied['class'] ?? '')), $classes))));
        $style = implode(';', array_filter(array_merge([rtrim((string) ($applied['style'] ?? ''), ';')], $styles)));
        $id    = (string) ($applied['id'] ?? ($attrs['anchor'] ?? ''));

        return ($id !== '' ? ' id="' . esc_attr($id) . '"' : '')
            . ($class !== '' ? ' class="' . esc_attr($class) . '"' : '')
            . ($style !== '' ? ' style="' . esc_attr($style) . '"' : '');
    }

    /**
     * Classes and inline style for an inner element of a block that applies some supports there
     * instead of on its outer element (the link of a button, the <img> of an image).
     *
     * @param string[] $features Top-level keys of the style attribute to include.
     *
     * @return array{class:string,style:string}
     */
    private static function innerSupports(array $a, array $features): array
    {
        $classes = [];
        $style   = array_intersect_key((array) ($a['style'] ?? []), array_flip($features));

        if (\in_array('color', $features, true)) {
            if (!empty($a['textColor'])) {
                $classes[] = 'has-' . _wp_to_kebab_case($a['textColor']) . '-color';
            }

            if (!empty($a['backgroundColor'])) {
                $classes[] = 'has-' . _wp_to_kebab_case($a['backgroundColor']) . '-background-color';
            }

            if (!empty($a['textColor']) || !empty($style['color']['text'])) {
                $classes[] = 'has-text-color';
            }

            if (!empty($a['backgroundColor']) || !empty($style['color']['background']) || !empty($a['gradient']) || !empty($style['color']['gradient'])) {
                $classes[] = 'has-background';
            }

            if (!empty($a['gradient'])) {
                $classes[] = 'has-' . _wp_to_kebab_case($a['gradient']) . '-gradient-background';
            }
        }

        if (\in_array('border', $features, true) && !empty($a['borderColor'])) {
            $classes[] = 'has-border-color';
            $classes[] = 'has-' . _wp_to_kebab_case($a['borderColor']) . '-border-color';
        }

        if (\in_array('typography', $features, true)) {
            if (!empty($a['fontSize'])) {
                $classes[] = 'has-' . _wp_to_kebab_case($a['fontSize']) . '-font-size';
            }

            if (!empty($a['fontSize']) || !empty($style['typography']['fontSize'])) {
                $classes[] = 'has-custom-font-size';
            }

            if (!empty($style['typography']['textAlign'])) {
                $classes[] = 'has-text-align-' . sanitize_html_class($style['typography']['textAlign']);
                unset($style['typography']['textAlign']);
            }
        }

        $engine = $style ? wp_style_engine_get_styles($style) : [];

        if (!empty($style['border']['color'])) {
            $classes[] = 'has-border-color';
        }

        return ['class' => implode(' ', array_unique($classes)), 'style' => rtrim((string) ($engine['css'] ?? ''), ';')];
    }

    /**
     * Move friendly text-alignment input to where this WordPress version keeps it.
     */
    private static function normalize(WP_Block_Type $type, array $attrs): array
    {
        $schema       = (array) $type->attributes;
        $support      = !empty($type->supports['typography']['textAlign']);
        $alignSupport = $type->supports['align'] ?? false;

        foreach (['textAlign', 'align'] as $key) {
            $value = $attrs[$key] ?? null;

            if (!\in_array($value, ['left', 'center', 'right'], true)) {
                continue;
            }

            if ($key === 'align') {
                // Block alignment (floating left or right, centring), where the block offers this value.
                if ($alignSupport === true || (\is_array($alignSupport) && \in_array($value, $alignSupport, true))) {
                    continue;
                }

                // Older WordPress: "align" is the paragraph's own text-alignment attribute.
                if (!$alignSupport && isset($schema['align'])) {
                    continue;
                }
            } elseif (isset($schema['textAlign'])) {
                continue;
            }

            unset($attrs[$key]);

            if ($support) {
                $attrs['style']['typography']['textAlign'] = $value;
            } elseif (isset($schema['textAlign'])) {
                $attrs['textAlign'] = $value;
            } elseif (!$alignSupport && isset($schema['align'])) {
                $attrs['align'] = $value;
            }
        }

        return $attrs;
    }

    private static function textAlignClass(array $a, string $key): string
    {
        // Where text alignment is a block support, apply_block_supports() adds the class.
        return \in_array($a[$key] ?? '', ['left', 'center', 'right'], true) ? 'has-text-align-' . $a[$key] : '';
    }

    /**
     * Attributes stored in the block comment: those not read back from the HTML and not at their default.
     */
    private static function commentAttributes(WP_Block_Type $type, array $attrs): array
    {
        $stored = [];

        foreach ($attrs as $key => $value) {
            $definition = $type->attributes[$key] ?? [];

            if (isset($definition['source']) || $value === null || (\array_key_exists('default', $definition) && $definition['default'] === $value)) {
                continue;
            }

            $stored[$key] = $value;
        }

        return $stored;
    }

    private static function defaults(WP_Block_Type $type): array
    {
        $defaults = [];

        foreach ((array) $type->attributes as $key => $definition) {
            if (\array_key_exists('default', $definition)) {
                $defaults[$key] = $definition['default'];
            }
        }

        return $defaults;
    }

    /**
     * @return array[]|WP_Error
     */
    private static function fromMarkup(string $markup)
    {
        $blocks = array_values(array_filter(parse_blocks(trim($markup)), static fn ($block) => $block['blockName'] !== null));

        if (!$blocks) {
            return new WP_Error('nomimcp_block_markup', __('"markup" must be block markup, starting with a block comment like <!-- wp:paragraph -->.', 'nomimcp'));
        }

        return $blocks;
    }

    /**
     * innerContent of a block with $count inner blocks between its opening and closing HTML.
     */
    private static function interleave(string $open, int $count, string $close): array
    {
        $content = [$open];

        for ($i = 0; $i < $count; $i++) {
            if ($i > 0) {
                $content[] = "\n\n";
            }

            $content[] = null;
        }

        $content[] = $close;

        return $content;
    }

    private static function rich(array $a, string $key): string
    {
        return trim((string) ($a[$key] ?? ''));
    }

    private static function cssValue($value): string
    {
        return trim(preg_replace('/[;{}<>"]/', '', (string) $value));
    }
}
