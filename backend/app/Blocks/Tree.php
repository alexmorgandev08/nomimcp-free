<?php

namespace NomiMCP\Blocks;

if (!defined('ABSPATH')) {
    exit;
}

use WP_Error;

/**
 * A post's content as a tree of blocks, addressed by path.
 *
 * A path is the position of a block at each level, counted from 0 and joined by dots:
 * "2" is the third top-level block, "2.0" is its first inner block.
 */
final class Tree
{
    private const MAX_NODES = 400;

    /**
     * @return array[] Parsed blocks, without the whitespace between them.
     */
    public static function parse(string $content): array
    {
        return self::clean(parse_blocks($content));
    }

    public static function serialize(array $blocks): string
    {
        return implode("\n\n", array_map('serialize_block', $blocks));
    }

    /**
     * @return int[]|WP_Error
     */
    public static function path(string $path)
    {
        $path = trim($path);

        if ($path === '') {
            return [];
        }

        if (!preg_match('/^\d+(\.\d+)*$/', $path)) {
            return new WP_Error('nomimcp_block_path', __('A block path looks like "2" or "2.0.1": the position at each level, starting at 0.', 'nomimcp'));
        }

        return array_map('intval', explode('.', $path));
    }

    /**
     * @param int[] $path
     *
     * @return array|WP_Error
     */
    public static function get(array $blocks, array $path)
    {
        $list  = $blocks;
        $block = null;

        foreach ($path as $index) {
            if (!isset($list[$index])) {
                return self::missing($path);
            }

            $block = $list[$index];
            $list  = $block['innerBlocks'];
        }

        return $block ?? new WP_Error('nomimcp_block_path', __('Give the path of a block.', 'nomimcp'));
    }

    /**
     * Apply a change to the list of blocks inside $parent (the top level for an empty path), and
     * rebuild every block above it so its HTML wraps the new children.
     *
     * @param int[]    $parent
     * @param callable $change fn(array $children): array|WP_Error
     *
     * @return array[]|WP_Error
     */
    public static function change(array $blocks, array $parent, callable $change)
    {
        if (!$parent) {
            $result = $change($blocks);

            return is_wp_error($result) ? $result : array_values($result);
        }

        $index = array_shift($parent);

        if (!isset($blocks[$index])) {
            return self::missing([$index]);
        }

        $children = self::change($blocks[$index]['innerBlocks'], $parent, $change);

        if (is_wp_error($children)) {
            return $children;
        }

        $rebuilt = Markup::withInner($blocks[$index], $children);

        if (is_wp_error($rebuilt)) {
            return $rebuilt;
        }

        $blocks[$index] = $rebuilt;

        return $blocks;
    }

    /**
     * Describe blocks for an AI app: path, name, attributes and inner blocks.
     *
     * @return array{blocks:array,truncated:bool}
     */
    public static function describe(array $blocks, string $prefix = '', int $depth = 99): array
    {
        $count = 0;

        return ['blocks' => self::nodes($blocks, $prefix, $depth, $count), 'truncated' => $count >= self::MAX_NODES];
    }

    private static function nodes(array $blocks, string $prefix, int $depth, int &$count): array
    {
        $nodes = [];

        foreach ($blocks as $index => $block) {
            if (++$count > self::MAX_NODES) {
                break;
            }

            $path = $prefix === '' ? (string) $index : $prefix . '.' . $index;
            $name = $block['blockName'] ?? 'core/freeform';
            $mode = $block['blockName'] === null ? 'markup' : Markup::mode($name);
            $node = ['path' => $path, 'name' => $name];

            if ($mode === 'markup') {
                // Its HTML is its own; it can be moved, removed or replaced, but not edited attribute by attribute.
                $node['attributes'] = (object) ($block['attrs'] ?? []);
                $node['text']       = Reader::text($block);
                $node['editable']   = false;
            } else {
                $node['attributes'] = (object) Reader::attributes($block);
            }

            if (!empty($block['innerBlocks'])) {
                if ($depth > 0) {
                    $node['inner'] = self::nodes($block['innerBlocks'], $path, $depth - 1, $count);
                } else {
                    $node['inner_count'] = \count($block['innerBlocks']);
                }
            }

            $nodes[] = $node;
        }

        return $nodes;
    }

    private static function clean(array $blocks): array
    {
        $kept = [];

        foreach ($blocks as $block) {
            if ($block['blockName'] === null && trim((string) $block['innerHTML']) === '') {
                continue;
            }

            $block['innerBlocks'] = self::clean($block['innerBlocks'] ?? []);
            $kept[]               = $block;
        }

        return $kept;
    }

    private static function missing(array $path): WP_Error
    {
        /* translators: %s: block path */
        return new WP_Error('nomimcp_block_path', sprintf(__('There is no block at path %s. Use get_blocks to see the current paths.', 'nomimcp'), implode('.', $path)));
    }
}
