---
name: seo-optimize
title: Optimize content for search
description: Use when improving the SEO of posts, pages or the whole site with the SEO plugin's fields, schema, redirects and the audit tools.
---
# Optimize content for search

## First

`get_seo_setup` says which SEO plugin is active and what it can do here: free or paid edition, the modules that are on, whether redirects, term SEO and plugin schema work, the sitemap, and which tools apply. `get_seo_settings` reads its site-wide settings (title templates per post type and taxonomy, noindex defaults, separator, social and knowledge graph, sitemap) with secrets left out; use `filter` with a post type name on sites with many types. These settings are changed by the user in the plugin's screens, not with these tools.

## One page

1. `get_post` and `get_seo_meta` for the page. Read the content before writing anything about it.
2. Write for the page's real topic:
   - **SEO title**: under 60 characters, the main phrase near the start, the site name at the end only if it fits.
   - **Meta description**: 120 to 155 characters, says what the reader gets, in the page's own language.
   - **Focus keyword**: the phrase a person would search for. One per page; do not reuse another page's.
3. `set_seo_meta` with only the fields you changed.
4. Leave `canonical` alone unless the same content exists at two addresses. Never set `noindex` on a page that should be found; `nofollow` is rarely right for a whole page.
5. Social sharing: `social_title`, `social_description` and `social_image` (a media ID or an image URL, about 1200 × 630) set the Open Graph preview, which X uses too. Set them only when the share preview should differ from the SEO title and description.

## The whole site

1. `seo_audit` page by page until `has_more` is false. Group the problems: missing descriptions, duplicates, thin pages, images without alt text.
2. Tell the user what you found and what you will fix, before fixing.
3. Fix in batches with `bulk_set_seo_meta` (up to 50 items; one undo reverts the batch). Write each title and description from that page's content, never from a template with the title pasted in.
4. Alt text: `list_media` with `missing_alt`, then `update_alt_text` describing what the image shows.
5. `find_broken_links` and fix the links in the content with `update_block`.
6. `content_inventory` shows pages with no links pointing in. Add links from related pages, with anchor text that says what the target is about.

## Schema (structured data)

1. `get_page_schema` on the published page first: it shows every JSON-LD block the page really outputs, from the SEO plugin, the theme and other plugins. Many types are already there; do not add them twice.
2. With Rank Math or SEOPress Pro, set the page's schema in the plugin: `set_schema_type` (such as Article, Product, Recipe, Event), then `update_schema_fields`. Get the field names from `find_schema_examples` on a post that has the same type; with SEOPress, `list_schema_fields` lists every field of a type with the kind of value it takes. With All in One SEO, `set_schema_type` only switches its default schema on or off.
3. For what the plugin does not make, or on a site without an SEO plugin, add a block with `save_custom_schema`: one schema.org object such as FAQPage, HowTo, Event or LocalBusiness, written from what the page really says. Every question in an FAQPage must be on the page, with the same answer.
4. Check with `get_page_schema` again, and tell the user Google's Rich Results Test can confirm it.

## Redirects

When a published page's address changes or a page is removed, redirect its old address with `create_redirect`: 301 to the closest page, or 410 when nothing replaces it. Never redirect everything to the home page. `list_redirects` first, so a redirect is not added twice or chained (A to B to C). Redirects need Rank Math, Yoast SEO Premium, SEOPress Pro or All in One SEO Pro; Yoast has only exact and regex matches, and its redirects are removed rather than switched off.

## Do not

- Stuff keywords, or write descriptions that promise what the page does not have.
- Change slugs of published pages.
- Touch term SEO (`set_term_seo_meta`) without being asked: category pages often rank already. With All in One SEO, term SEO needs its Pro edition and terms have no focus keyword; Yoast has no nofollow for terms.
