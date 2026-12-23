<?php

namespace NomiMCP\Blocks;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Activity\Recorder;
use NomiMCP\Mcp\Policy;
use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;
use WP_Error;
use WP_Post;

/**
 * Block-level reading and editing of any content the block editor edits: posts, pages, templates,
 * template parts, navigation menus and synced patterns.
 */
final class BlockTools
{
    /** Content that changes the whole site, not one post. Editing it needs the "admin" preset. */
    public const SITE_TYPES = ['wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles'];

    private const BLOCK_SCHEMA = [
        'type'       => 'object',
        'properties' => [
            'name'       => ['type' => 'string', 'description' => 'Block type, for example "core/paragraph".'],
            'attributes' => ['type' => 'object', 'description' => 'Attributes of the block. Text goes here too, for example {"content": "Hello"} for a paragraph.'],
            'inner'      => ['type' => 'array', 'description' => 'Blocks inside this block, in the same shape.', 'items' => ['type' => 'object']],
            'markup'     => ['type' => 'string', 'description' => 'Instead of name and attributes: ready-made block markup. Only for blocks that cannot be built from attributes; it is saved as given and not checked.'],
        ],
    ];

    public static function tools(): array
    {
        $postId   = ['post_id' => ['type' => 'integer', 'description' => 'ID of the post, page, template, template part, navigation menu or synced pattern.']];
        $blocks   = ['type' => 'array', 'items' => self::BLOCK_SCHEMA];
        $position = [
            'parent'   => ['type' => 'string', 'description' => 'Path of the block to put them inside. Leave out for the top level.'],
            'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Where among the existing blocks, counted from 0. Leave out to add at the end.'],
        ];
        $pathHelp = 'Paths come from get_blocks: "2" is the third top-level block, "2.0" its first inner block.';

        return [
            [
                'name'        => 'list_block_types',
                'label'       => 'List block types',
                'description' => 'List the block types available on this site and how each can be written: "attributes" (give name and attributes) or "markup" (needs ready-made block markup).',
                'group'       => 'Blocks',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['search' => ['type' => 'string'], 'category' => ['type' => 'string', 'description' => 'For example text, media, design, widgets, theme, embed.']],
                'handler'     => [self::class, 'listTypes'],
            ],
            [
                'name'        => 'get_block_type',
                'label'       => 'Get block type',
                'description' => 'Get the attributes a block type accepts, with their types and defaults, and which blocks it may contain or sit inside.',
                'group'       => 'Blocks',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['name' => ['type' => 'string']],
                'required'    => ['name'],
                'handler'     => [self::class, 'getType'],
            ],
            [
                'name'        => 'get_blocks',
                'label'       => 'Get blocks',
                'description' => 'Read content as a tree of blocks, each with its path, type and attributes. Use the paths with the other block tools.',
                'group'       => 'Blocks',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => $postId + [
                    'path'  => ['type' => 'string', 'description' => 'Only this block and what is inside it.'],
                    'depth' => ['type' => 'integer', 'minimum' => 0, 'description' => 'How many levels of inner blocks to include. Leave out for all.'],
                ],
                'required' => ['post_id'],
                'handler'  => [self::class, 'getBlocks'],
            ],
            [
                'name'        => 'insert_blocks',
                'label'       => 'Insert blocks',
                'description' => 'Add blocks to content, at the top level or inside another block. Existing blocks are not touched. ' . $pathHelp,
                'group'       => 'Blocks',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $postId + ['blocks' => $blocks] + $position,
                'required'    => ['post_id', 'blocks'],
                'handler'     => [self::class, 'insert'],
            ],
            [
                'name'        => 'update_block',
                'label'       => 'Update block',
                'description' => 'Change attributes of one block; only the attributes you send change. Send "inner" to replace the blocks inside it. Set an attribute to null to remove it. ' . $pathHelp,
                'group'       => 'Blocks',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $postId + [
                    'path'       => ['type' => 'string'],
                    'attributes' => ['type' => 'object'],
                    'inner'      => $blocks,
                ],
                'required' => ['post_id', 'path'],
                'handler'  => [self::class, 'update'],
            ],
            [
                'name'        => 'remove_blocks',
                'label'       => 'Remove blocks',
                'description' => 'Remove blocks, with everything inside them. ' . $pathHelp,
                'group'       => 'Blocks',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $postId + ['paths' => ['type' => 'array', 'items' => ['type' => 'string']]],
                'required'    => ['post_id', 'paths'],
                'handler'     => [self::class, 'remove'],
            ],
            [
                'name'        => 'move_block',
                'label'       => 'Move block',
                'description' => 'Move one block, with everything inside it, to another place in the same content. ' . $pathHelp,
                'group'       => 'Blocks',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $postId + ['path' => ['type' => 'string']] + $position,
                'required'    => ['post_id', 'path'],
                'handler'     => [self::class, 'move'],
            ],
            [
                'name'        => 'set_blocks',
                'label'       => 'Replace all blocks',
                'description' => 'Replace the whole content with the given blocks. To change part of the content, use insert_blocks, update_block or remove_blocks instead.',
                'group'       => 'Blocks',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $postId + ['blocks' => $blocks],
                'required'    => ['post_id', 'blocks'],
                'handler'     => [self::class, 'set'],
            ],
            [
                'name'        => 'list_patterns',
                'label'       => 'List patterns',
                'description' => 'List ready-made block patterns from the theme and plugins: whole sections such as heroes, pricing tables and footers.',
                'group'       => 'Blocks',
                'risk'        => 'read',
                'cap'         => 'edit_posts',
                'input'       => ['search' => ['type' => 'string'], 'category' => ['type' => 'string']],
                'handler'     => [self::class, 'listPatterns'],
            ],
            [
                'name'        => 'insert_pattern',
                'label'       => 'Insert pattern',
                'description' => 'Insert a block pattern into content. Its blocks can then be changed with update_block.',
                'group'       => 'Blocks',
                'risk'        => 'write',
                'cap'         => 'edit_posts',
                'input'       => $postId + ['pattern' => ['type' => 'string', 'description' => 'Pattern name from list_patterns.']] + $position,
                'required'    => ['post_id', 'pattern'],
                'handler'     => [self::class, 'insertPattern'],
            ],
        ];
    }

    public static function listTypes(array $in): array
    {
        $search = strtolower((string) ($in['search'] ?? ''));
        $types  = [];

        foreach (WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type) {
            if (!empty($in['category']) && $type->category !== $in['category']) {
                continue;
            }

            if ($search !== '' && strpos(strtolower($name . ' ' . $type->title . ' ' . implode(' ', (array) $type->keywords)), $search) === false) {
                continue;
            }

            if (($type->supports['inserter'] ?? true) === false && empty($type->parent) && empty($type->ancestor)) {
                continue;
            }

            $types[] = [
                'name'     => $name,
                'title'    => $type->title,
                'category' => (string) $type->category,
                'write_as' => Markup::mode($name) === 'markup' ? 'markup' : 'attributes',
            ];
        }

        return ['block_types' => $types, 'count' => \count($types)];
    }

    public static function getType(array $in)
    {
        $name = strpos((string) $in['name'], '/') === false ? 'core/' . $in['name'] : (string) $in['name'];
        $type = WP_Block_Type_Registry::get_instance()->get_registered($name);

        if (!$type) {
            return new WP_Error('nomimcp_block_unknown', __('This block type is not registered on this site.', 'nomimcp'));
        }

        $attributes = [];

        foreach ((array) $type->attributes as $key => $definition) {
            $attributes[$key] = array_intersect_key($definition, array_flip(['type', 'enum', 'default']));
        }

        return [
            'name'        => $name,
            'title'       => $type->title,
            'description' => $type->description,
            'write_as'    => Markup::mode($name) === 'markup' ? 'markup' : 'attributes',
            'attributes'  => $attributes,
            'parent'      => $type->parent,
            'ancestor'    => $type->ancestor,
            'allowed_inner_blocks' => $type->allowed_blocks,
            'styles'      => array_column((array) $type->styles, 'name'),
            'example'     => $type->example['attributes'] ?? null,
        ];
    }

    public static function getBlocks(array $in)
    {
        $post = self::post($in, false);

        if (is_wp_error($post)) {
            return $post;
        }

        $blocks = Tree::parse($post->post_content);
        $prefix = '';

        if (isset($in['path']) && $in['path'] !== '') {
            $path = Tree::path((string) $in['path']);

            if (is_wp_error($path)) {
                return $path;
            }

            $block = Tree::get($blocks, $path);

            if (is_wp_error($block)) {
                return $block;
            }

            // Describe the one block under its own path.
            $last   = array_pop($path);
            $prefix = implode('.', $path);
            $tree   = Tree::describe([$last => $block], $prefix, (int) ($in['depth'] ?? 99));
        } else {
            $tree = Tree::describe($blocks, '', (int) ($in['depth'] ?? 99));
        }

        return ['post_id' => $post->ID, 'title' => $post->post_title, 'type' => $post->post_type, 'status' => $post->post_status] + $tree;
    }

    public static function insert(array $in)
    {
        $new = Markup::buildAll((array) ($in['blocks'] ?? []));

        if (is_wp_error($new)) {
            return $new;
        }

        return self::edit($in, static function (array $blocks) use ($in, $new) {
            return self::place($blocks, $new, $in);
        }, sprintf('Inserted %d block%s into', \count($new), \count($new) === 1 ? '' : 's'));
    }

    public static function update(array $in)
    {
        $path = Tree::path((string) ($in['path'] ?? ''));

        if (is_wp_error($path) || !$path) {
            return is_wp_error($path) ? $path : new WP_Error('nomimcp_block_path', __('Give the path of the block to update.', 'nomimcp'));
        }

        $inner = null;

        if (isset($in['inner'])) {
            $inner = Markup::buildAll((array) $in['inner']);

            if (is_wp_error($inner)) {
                return $inner;
            }
        }

        $index = array_pop($path);

        return self::edit($in, static function (array $blocks) use ($in, $path, $index, $inner) {
            return Tree::change($blocks, $path, static function (array $children) use ($in, $index, $inner) {
                if (!isset($children[$index])) {
                    return new WP_Error('nomimcp_block_path', __('There is no block at this path. Use get_blocks to see the current paths.', 'nomimcp'));
                }

                $block   = $children[$index];
                $changes = (array) ($in['attributes'] ?? []);

                if ($changes && Markup::mode((string) $block['blockName']) === 'markup') {
                    /* translators: %s: block name */
                    return new WP_Error('nomimcp_block_markup', sprintf(__('%s saves its own HTML, so its attributes cannot be changed here. Replace it with insert_blocks and remove_blocks, or leave it to the block editor.', 'nomimcp'), $block['blockName'] ?? 'This content'));
                }

                if ($changes) {
                    $css = Markup::refuseCustomCss($changes);

                    if ($css) {
                        return $css;
                    }

                    $attributes = array_filter(array_replace(Reader::attributes($block), $changes), static fn ($value) => $value !== null);
                    $block      = Markup::rebuild($block['blockName'], $attributes, $inner ?? $block['innerBlocks']);
                } elseif ($inner !== null) {
                    $block = Markup::withInner($block, $inner);
                }

                if (is_wp_error($block)) {
                    return $block;
                }

                $children[$index] = $block;

                return $children;
            });
        }, 'Updated a block in');
    }

    public static function remove(array $in)
    {
        $paths = [];

        foreach ((array) ($in['paths'] ?? []) as $raw) {
            $path = Tree::path((string) $raw);

            if (is_wp_error($path) || !$path) {
                return is_wp_error($path) ? $path : new WP_Error('nomimcp_block_path', __('Give the paths of the blocks to remove.', 'nomimcp'));
            }

            $paths[] = $path;
        }

        // Deepest and last first, so removing one block does not shift the path of the next.
        usort($paths, static fn ($a, $b) => \count($b) <=> \count($a) ?: $b <=> $a);

        return self::edit($in, static function (array $blocks) use ($paths) {
            foreach ($paths as $path) {
                $index  = array_pop($path);
                $blocks = Tree::change($blocks, $path, static function (array $children) use ($index) {
                    if (!isset($children[$index])) {
                        return new WP_Error('nomimcp_block_path', __('One of the paths does not exist. Use get_blocks to see the current paths.', 'nomimcp'));
                    }

                    unset($children[$index]);

                    return $children;
                });

                if (is_wp_error($blocks)) {
                    return $blocks;
                }
            }

            return $blocks;
        }, sprintf('Removed %d block%s from', \count($paths), \count($paths) === 1 ? '' : 's'));
    }

    public static function move(array $in)
    {
        $path = Tree::path((string) ($in['path'] ?? ''));

        if (is_wp_error($path) || !$path) {
            return is_wp_error($path) ? $path : new WP_Error('nomimcp_block_path', __('Give the path of the block to move.', 'nomimcp'));
        }

        if (isset($in['parent']) && strpos((string) $in['parent'] . '.', implode('.', $path) . '.') === 0) {
            return new WP_Error('nomimcp_block_path', __('A block cannot be moved inside itself.', 'nomimcp'));
        }

        return self::edit($in, static function (array $blocks) use ($in, $path) {
            $block = Tree::get($blocks, $path);

            if (is_wp_error($block)) {
                return $block;
            }

            // Mark the block instead of removing it first, so the target path still means what the caller saw.
            $marker = '__nomimcp_moving';
            $index  = array_pop($path);
            $blocks = Tree::change($blocks, $path, static function (array $children) use ($index, $marker) {
                $children[$index][$marker] = true;

                return $children;
            });

            if (is_wp_error($blocks)) {
                return $blocks;
            }

            $blocks = self::place($blocks, [$block], $in);

            return is_wp_error($blocks) ? $blocks : self::dropMarked($blocks, $marker);
        }, 'Moved a block in');
    }

    public static function set(array $in)
    {
        $new = Markup::buildAll((array) ($in['blocks'] ?? []));

        if (is_wp_error($new)) {
            return $new;
        }

        return self::edit($in, static fn () => $new, 'Replaced the content of');
    }

    public static function listPatterns(array $in): array
    {
        $search   = strtolower((string) ($in['search'] ?? ''));
        $patterns = [];

        foreach (WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern) {
            if (!empty($in['category']) && !\in_array($in['category'], (array) ($pattern['categories'] ?? []), true)) {
                continue;
            }

            if ($search !== '' && strpos(strtolower($pattern['name'] . ' ' . $pattern['title'] . ' ' . ($pattern['description'] ?? '')), $search) === false) {
                continue;
            }

            if (($pattern['inserter'] ?? true) === false) {
                continue;
            }

            $patterns[] = [
                'name'        => $pattern['name'],
                'title'       => $pattern['title'],
                'description' => (string) ($pattern['description'] ?? ''),
                'categories'  => array_values((array) ($pattern['categories'] ?? [])),
            ];
        }

        return ['patterns' => \array_slice($patterns, 0, 100), 'count' => \count($patterns)];
    }

    public static function insertPattern(array $in)
    {
        $pattern = WP_Block_Patterns_Registry::get_instance()->get_registered((string) ($in['pattern'] ?? ''));

        if (!$pattern) {
            return new WP_Error('nomimcp_pattern_unknown', __('Pattern not found. Use list_patterns to see the names.', 'nomimcp'));
        }

        // Pattern content is written by its author as valid block markup.
        $new = Tree::parse((string) $pattern['content']);

        return self::edit($in, static fn (array $blocks) => self::place($blocks, $new, $in), sprintf('Inserted pattern "%s" into', $pattern['title']));
    }

    /**
     * Load the content, apply a change to its blocks, save, and report.
     *
     * @param callable $change fn(array $blocks): array|WP_Error
     */
    public static function edit(array $in, callable $change, string $verb)
    {
        $post = self::post($in, true);

        if (is_wp_error($post)) {
            return $post;
        }

        $blocks = $change(Tree::parse($post->post_content));

        if (is_wp_error($blocks)) {
            return $blocks;
        }

        Recorder::snapshotPost($post->ID, ['post_content']);

        $saved = wp_update_post(wp_slash(['ID' => $post->ID, 'post_content' => Tree::serialize($blocks)]), true);

        if (is_wp_error($saved)) {
            return $saved;
        }

        $tree = Tree::describe(Tree::parse(get_post($post->ID)->post_content), '', 1);

        return [
            'post_id'   => $post->ID,
            'blocks'    => $tree['blocks'],
            'edit_link' => get_edit_post_link($post->ID, 'raw'),
            '_summary'  => sprintf('%s "%s"', $verb, $post->post_title),
        ];
    }

    /**
     * Put $new among the children of the block at "parent" (or the top level), at "position".
     *
     * @return array[]|WP_Error
     */
    private static function place(array $blocks, array $new, array $in)
    {
        $parent = Tree::path((string) ($in['parent'] ?? ''));

        if (is_wp_error($parent)) {
            return $parent;
        }

        return Tree::change($blocks, $parent, static function (array $children) use ($new, $in) {
            $position = isset($in['position']) ? min(\count($children), max(0, (int) $in['position'])) : \count($children);
            array_splice($children, $position, 0, $new);

            return $children;
        });
    }

    private static function dropMarked(array $blocks, string $marker): array
    {
        $kept = [];

        foreach ($blocks as $block) {
            if (!empty($block[$marker])) {
                continue;
            }

            $before               = \count($block['innerBlocks']);
            $block['innerBlocks'] = self::dropMarked($block['innerBlocks'], $marker);

            if (\count($block['innerBlocks']) !== $before) {
                $block = Markup::withInner($block, $block['innerBlocks']);
            }

            $kept[] = $block;
        }

        return $kept;
    }

    /**
     * @return WP_Post|WP_Error
     */
    private static function post(array $in, bool $forWrite)
    {
        $post = get_post((int) ($in['post_id'] ?? 0));

        if (!$post || !current_user_can('edit_post', $post->ID)) {
            return new WP_Error('nomimcp_not_found', __('Content not found, or your role may not edit it.', 'nomimcp'));
        }

        if ($post->post_status === 'trash') {
            return new WP_Error('nomimcp_in_trash', __('This item is in the trash.', 'nomimcp'));
        }

        if ($forWrite && \in_array($post->post_type, self::SITE_TYPES, true)) {
            $check = Policy::check(['name' => 'site_editor', 'risk' => 'admin', 'cap' => 'edit_theme_options']);

            if (is_wp_error($check)) {
                return new WP_Error('nomimcp_preset', __('Templates, template parts and navigation affect the whole site, so changing them needs the Content and design preset.', 'nomimcp'));
            }
        }

        return $post;
    }
}
