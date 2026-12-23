---
name: edit-blocks
title: Edit content with blocks
description: Use when adding to or changing the content of a post, page, template or navigation menu block by block.
---
# Edit content with blocks

WordPress content is a tree of blocks. Work on the tree, not on raw HTML.

## Steps

1. **Read first.** Call `get_blocks` for the post. Note the `path` of each block ("2" is the third top-level block, "2.0" its first inner block). Paths change after every insert, move or removal, so use the paths from the latest result.
2. **Change the smallest thing.** To change text or a setting, use `update_block` on that one block and send only the attributes that change. Do not rebuild a page with `set_blocks` to change one paragraph.
3. **Build with real blocks.** Use `core/heading`, `core/paragraph`, `core/list`, `core/image`, `core/buttons`, `core/columns`, `core/group`. Do not put a whole section into one `core/html` block: the owner could not edit it visually afterwards.
4. **Check attributes when unsure.** `get_block_type` lists what a block accepts. An unknown attribute is refused, with the valid names in the error.
5. **Prefer patterns for whole sections.** `list_patterns` shows ready-made sections from the theme (hero, pricing, call to action). `insert_pattern`, then adjust texts with `update_block`.

## Block rules

- Text goes in attributes: `{"name": "core/paragraph", "attributes": {"content": "Hello"}}`. Inline formatting is HTML inside the text: `<strong>`, `<em>`, `<a href>`.
- A list is `core/list` with `core/list-item` blocks inside. Buttons are `core/buttons` with `core/button` inside. Columns are `core/columns` with `core/column` inside.
- Images need a `url`. Upload with `upload_media` first and pass its `url` and `id`. Always set `alt`.
- Use the site's named colours and sizes (`textColor`, `backgroundColor`, `fontSize` with a slug from `get_global_styles`) before custom values. They follow the theme when it changes.
- One `h1` per page is the title, which the theme prints. Start content headings at level 2 and do not skip levels.
- Blocks marked `"editable": false` in `get_blocks` save their own HTML. You can move or remove them, or add inner blocks, but not change their attributes. Leave them alone unless asked.

## Templates and navigation (block themes)

- `list_templates` and `get_template` read templates and template parts. To change one, call `customize_template` to get a `post_id`, then use the block tools with it.
- Navigation menus are posts made of `core/navigation-link` and `core/navigation-submenu` blocks: `list_navigation_menus`, then the block tools.
- These change every page of the site. Say what you are about to change before doing it.

## After editing

Tell the user what changed and give the `edit_link`. Each change has an `activity_id`; `undo_action` reverts it.
