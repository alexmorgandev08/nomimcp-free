<?php

namespace NomiMCP\Blocks;

if (!defined('ABSPATH')) {
    exit;
}

use WP_HTML_Tag_Processor;

/**
 * Reads the attributes of a stored block, including those the editor keeps in the block's HTML
 * (the text of a paragraph, the address of an image) instead of in the block comment.
 */
final class Reader
{
    /**
     * All attributes of a parsed block: those in the comment, plus those read from its HTML for the
     * block types Markup can write.
     */
    public static function attributes(array $block): array
    {
        $attrs = (array) ($block['attrs'] ?? []);
        $html  = (string) ($block['innerHTML'] ?? '');
        $first = \is_string($block['innerContent'][0] ?? null) ? $block['innerContent'][0] : '';
        $last  = \is_string(end($block['innerContent'])) ? end($block['innerContent']) : '';

        switch ($block['blockName']) {
            case 'core/paragraph':
                return $attrs + self::inner($html, 'p', 'content');

            case 'core/heading':
                if (preg_match('/<h([1-6])\b[^>]*>(.*)<\/h\1>/s', $html, $m)) {
                    $attrs += ['content' => trim($m[2])];
                }

                return $attrs;

            case 'core/list-item':
                $content = preg_replace('/^\s*<li\b[^>]*>/', '', $first);

                return $attrs + ['content' => trim(empty($block['innerBlocks']) ? preg_replace('/<\/li>\s*$/', '', $content) : $content)];

            case 'core/quote':
                return $attrs + self::inner($last, 'cite', 'citation');

            case 'core/pullquote':
                return $attrs + self::inner($html, 'p', 'value') + self::inner($html, 'cite', 'citation');

            case 'core/code':
                return $attrs + self::inner($html, 'code', 'content');

            case 'core/preformatted':
            case 'core/verse':
                return $attrs + self::inner($html, 'pre', 'content');

            case 'core/details':
                $attrs += self::inner($first, 'summary', 'summary');

                return $attrs + self::tagAttributes($first, 'details', ['name' => 'name']);

            case 'core/image':
                return $attrs
                    + self::tagAttributes($html, 'img', ['url' => 'src', 'alt' => 'alt', 'title' => 'title'])
                    + self::tagAttributes($html, 'a', ['href' => 'href', 'linkTarget' => 'target', 'rel' => 'rel', 'linkClass' => 'class'])
                    + self::inner($html, 'figcaption', 'caption');

            case 'core/button':
                $tag = strpos($html, '<button') !== false ? 'button' : 'a';

                return $attrs
                    + self::tagAttributes($html, $tag, ['url' => 'href', 'linkTarget' => 'target', 'rel' => 'rel', 'title' => 'title'])
                    + self::inner($html, $tag, 'text');

            case 'core/embed':
                return $attrs + self::inner($html, 'figcaption', 'caption');

            case 'core/html':
                return $attrs + ['content' => trim($html)];

            case 'core/shortcode':
                return $attrs + ['text' => trim($html)];

            case 'core/table':
                return $attrs + self::table($html) + self::inner($html, 'figcaption', 'caption');
        }

        return $attrs;
    }

    /**
     * Plain text of a block, for blocks whose attributes cannot be read.
     */
    public static function text(array $block, int $limit = 300): string
    {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) ($block['innerHTML'] ?? ''))));

        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit) . '…' : $text;
    }

    /**
     * Inner HTML of the first element with this tag.
     */
    private static function inner(string $html, string $tag, string $as): array
    {
        return preg_match('/<' . $tag . '\b[^>]*>(.*)<\/' . $tag . '>/s', $html, $m) ? [$as => trim($m[1])] : [];
    }

    /**
     * @param array<string,string> $map Block attribute => HTML attribute.
     */
    private static function tagAttributes(string $html, string $tag, array $map): array
    {
        $found     = [];
        $processor = new WP_HTML_Tag_Processor($html);

        if ($processor->next_tag($tag)) {
            foreach ($map as $attribute => $htmlName) {
                $value = $processor->get_attribute($htmlName);

                if (\is_string($value)) {
                    $found[$attribute] = $value;
                }
            }
        }

        return $found;
    }

    private static function table(string $html): array
    {
        $sections = [];

        foreach (['head' => 'thead', 'body' => 'tbody', 'foot' => 'tfoot'] as $key => $tag) {
            if (!preg_match('/<' . $tag . '\b[^>]*>(.*?)<\/' . $tag . '>/s', $html, $section)) {
                continue;
            }

            preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/s', $section[1], $rows);

            foreach ($rows[1] as $row) {
                preg_match_all('/<(t[hd])\b([^>]*)>(.*?)<\/\1>/s', $row, $cells, PREG_SET_ORDER);

                $sections[$key][] = ['cells' => array_map(static function ($cell) {
                    $data = ['content' => $cell[3], 'tag' => $cell[1]];

                    foreach (['align' => 'data-align', 'colspan' => 'colspan', 'rowspan' => 'rowspan'] as $name => $attribute) {
                        if (preg_match('/\b' . $attribute . '="([^"]*)"/', $cell[2], $m)) {
                            $data[$name] = $m[1];
                        }
                    }

                    return $data;
                }, $cells)];
            }
        }

        return $sections;
    }
}
