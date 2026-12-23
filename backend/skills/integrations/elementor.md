---
name: elementor-read
title: Read Elementor pages
description: Use when asked about a page that is built with Elementor, its templates, widgets, global colours and fonts, classes or variables, or to check an Elementor page for problems.
---
# Read Elementor pages

An Elementor page is a tree: containers hold widgets and other containers. Do not read an Elementor page through its post content, which is only a copy; use the `el_` tools.

These tools read Elementor. None of them changes a page, a template or the site settings. When the user wants a change, say what to change and where: the user makes it in the Elementor editor or under Elementor → Site Settings.

## Look first

1. `el_get_setup` once: Elementor and Pro versions, containers, and whether the atomic elements, global classes, variables and interactions exist here. Its `issues` say what this site does not have.
2. `el_get_site_settings`: global colours and fonts, content width, and whether the site uses containers.

## Pages

- `el_get_page` reads a page or template as a tree of containers and widgets, each with its ID and settings. With `element_id` it reads one element and what is inside it; `depth` limits how deep it goes (deeper elements show only `children_count`). `page_settings` holds page-level settings such as the layout and `hide_title`; `edit_link` opens the page in the editor.
- `el_list_widgets` lists the widgets available (filter by `search` or `category`); `el_get_widget_schema` gives the settings a widget or `container` accepts, with types, defaults and choices, to explain what a setting does.
- Settings that use a global colour or font are under `__globals__`, such as `"title_color": "globals/colors?id=primary"`; match the id with `el_get_site_settings`. Dynamic tags are under `__dynamic__`.

## Check a page

`el_lint_page` reports widgets whose plugin is off, settings that do nothing, empty containers, duplicate IDs, missing global colours, fonts, classes, variables and dynamic tags, images without a picture or alt text, buttons that link nowhere, more than one H1 and fixed colours. Each issue has a level (error, warning, info) and the element ID. Report the errors first, then the rest, with where to fix each in the editor. It changes nothing.

## Templates

`el_list_templates` lists saved templates (filter by `type`, `status`, `search`), most recently changed first; read one with `el_get_page` and its `template_id`. For a Theme Builder template (header, footer, single, archive, popup), `el_get_template_conditions` shows where it is shown; it needs Elementor Pro.

## Design system

- **Global colours and fonts:** `el_get_site_settings`.
- **Variables** (Elementor 3.30+): `el_list_variables` lists the colours, fonts and sizes that atomic elements and classes refer to by id.
- **Global classes** (Elementor 3.30+): `el_list_global_classes`, with their styles. `el_get_style_schema` lists the CSS properties they take, and with `property` the shape of one value.
- **Where something is used:** `el_find_usage` with `kind` (class, variable, color, font, template or widget) and its `id` lists the pages and element IDs that use it, and for a variable the classes too. Use it before the user deletes or renames one, to say what would change.

## Atomic elements

Elementor 4's atomic elements (`e-heading`, `e-paragraph`, `e-button`, `e-div-block`, `e-flexbox`…) keep typed values and their own styles. `el_get_page` shows an atomic element's `styles` (by style ID) and how many interactions it has; `el_list_interactions` lists its animations (trigger, effect, duration, delay). Classic widgets use their Motion Effects settings instead.

## Dynamic content

`el_list_dynamic_tags` lists what a widget can show instead of fixed text (post title, featured image, ACF fields…); narrow it with `group` (post, site, acf…) or `category` (text, url, image…). `el_get_dynamic_tag` gives one tag's categories (which settings it fits) and its own settings, such as the field `key` of a custom field tag.
