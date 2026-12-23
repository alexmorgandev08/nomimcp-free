---
name: acf-content-model
title: Read ACF fields and content types
description: Use when asked about custom fields, field groups, custom post types or taxonomies made with Advanced Custom Fields, or about the ACF field values of a post, term, user or options page.
---
# Read ACF fields and content types

These tools read Advanced Custom Fields. None of them changes a field group, a field value, a post type or a taxonomy. When the user wants a change, say what to change and where: the user makes it in the ACF screens, or on the post, term or options page itself.

## Look first

`acf_check_setup` says whether this is ACF free or Pro and what that allows: post types and taxonomies need ACF 6.1, options pages ACF Pro 6.2, and repeater, flexible content, gallery and clone fields ACF Pro. It also counts the field groups, post types, taxonomies and options pages.

`acf_list_field_groups` (pass `post_type` to see only the groups on one post type), `acf_list_content_types` and `acf_list_options_pages` show what exists; `acf_get_content_type` reads one post type, taxonomy or options page in full, by key or slug. Each field group has a `source`: "db" (made in the ACF screens), "json" (Local JSON) or "php" (registered in code, changed only in code).

## Fields

- `acf_get_field_group` reads a group with every setting, its location rules and all its fields, sub-fields and flexible content layouts included. Each field has a `label`, a `name` (what values are stored under) and a `type`.
- `acf_list_field_types` lists the field types this site has.
- A field shows on the site only where the theme prints it. If the user asks why a value does not appear, say that the template must print the field.

## Values

`acf_get_values` takes a post ID, `term_12`, `user_3`, `comment_7`, `option`, or `option:<post_id>` for an options page with its own post_id. It takes `fields` to read only some (by name or key), `format: false` for stored values (IDs instead of image or post arrays), and `include_empty` to list the fields that apply to the object but have no value yet.

Values on users and comments can be personal data: use them for the task, do not copy them elsewhere, and do not show more of them than the task needs.

## Options pages

Site-wide settings such as a phone number or social links often live on an options page. Its values are kept under its `post_id`, "options" unless it sets one: read them with the object `option`, or `option:<post_id>`. The menu slug is not the post_id; `acf_list_options_pages` gives both.
