---
name: meta-box-read
title: Read a Meta Box content model
description: Use when asked about the custom post types, taxonomies, field groups, settings pages, relationships or field values a site has made with Meta Box.
---
# Read a Meta Box content model

These tools read what Meta Box defines and the values it keeps. None of them changes a post type, a field group, a settings page, a relationship or a value. When the user wants a change, say what to change and where: the user makes it in Meta Box.

Start with `metabox_check_setup`. Meta Box is split into extensions (Builder, Custom Post Types, Settings Page, Relationships, Group, Term, User and Comment Meta …); the check says which are on, which tools they unlock, and how many field groups come from the builder and how many from code. A tool that needs an extension that is off returns an error that names it.

## What exists

- `metabox_list_field_groups` lists every field group with where it shows; pass `post_type` to see only the groups on one post type. `metabox_get_field_group` reads one with its fields, its place on the edit screen (`context`, `priority`) and whether it was made in the builder or in code.
- `metabox_list_post_types` and `metabox_list_taxonomies` list the ones made with MB Custom Post Types; `metabox_get_post_type` and `metabox_get_taxonomy` read one with every setting.
- `metabox_list_field_types` lists the kinds of field. `metabox_get_field_type` lists the settings a field of one type takes, such as `options` for select, or `post_type` and `field_type` for post.

## Site-wide settings

`metabox_list_settings_pages` lists the settings pages made with MB Settings Page. `metabox_get_settings_page` shows a page's option name and the field groups on it. Its values use the object `setting:<option name>`.

## Linking content

`metabox_list_relationships` lists the relationships (such as events to speakers). `metabox_get_relationship` shows both sides' settings and how many connections there are; `include_connections` adds the first 25 pairs. `metabox_list_connected` lists what one object is connected to, a page at a time (`limit`, `offset`); `direction` "to" lists what points to it.

## Values

`metabox_get_values` with `post:12`, `term:5`, `user:3`, `comment:9` or `setting:<option>` reads every field that applies. Pass `fields` to read only those, or `group` (a field group id) to read only that group's fields. Images and files come back as attachment IDs, cloned (repeating) fields as a list.

Values on users can be personal data: use them for the task, do not copy them elsewhere, and do not show more of them than the task needs.
