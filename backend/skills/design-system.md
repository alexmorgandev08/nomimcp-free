---
name: design-system
title: Work with the design system
description: Use when creating a design system for the site, or when building or restyling pages so they match it.
---
# Work with the design system

A design system keeps every page looking like the same site. `get_design` returns the active one.

## Who decides the design

`get_site_context` returns `design_owner`: the one place that holds the site's colours, fonts and spacing. Follow its `rules`.

- `design_system`: use the saved design system and map its values onto the theme or builder. Do not invent new values.
- `builder`: use the page builder's own global colours, fonts, classes and variables (its design or site settings tools). Do not style its pages with the block editor or theme settings.
- `theme`: use the theme's global styles or settings.

Never set the same colour or font in two places. If the user asks for a change in a place that is not the owner, say so and change it in the owner instead, unless they insist.

## Following it

- Use its colours by slug (`textColor`, `backgroundColor`), not by hex value, when they are in the theme palette (`get_global_styles` shows the palette). Use its font sizes by slug.
- Use only its colours. Do not introduce a new accent colour for one section.
- Body text and headings use its fonts. Buttons use its button colours and radius.
- Read its `rules` and follow them. They win over your own taste.

## Creating one

1. Read what exists: `get_global_styles` for the theme's palette, fonts and sizes; look at the home page with `get_blocks`.
2. Ask the user for brand colours and fonts if they have them. Otherwise derive them from the theme.
3. `save_design` with:
   - 5 to 8 colours, each with `name`, `slug`, `value` (hex) and `use`. Include a text colour and a background colour with slugs `text` and `background`, so readability can be checked.
   - `fonts`: `heading` and `body`.
   - `font_sizes` and `spacing`: a small scale, 4 to 6 steps each.
   - `buttons`: `background`, `text`, `radius`.
   - `rules`: tone of voice, layout habits, things to avoid.
4. Fix every problem `save_design` reports. Text needs a contrast of at least 4.5:1 with its background.
5. `activate_design`. With `apply_to_theme: true` on a block theme, its palette, sizes and fonts are added to the theme so blocks can use them by name. Tell the user this changes the editor's colour and size choices site-wide.
