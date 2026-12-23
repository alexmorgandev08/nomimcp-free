---
name: write-content
title: Write and publish content
description: Use when creating or rewriting posts and pages, from draft to publication.
---
# Write and publish content

## Before writing

1. `get_site_context`: follow the owner's instructions and the design system's rules on tone.
2. Look at two or three published posts (`list_posts`, `get_post`) to match length, heading style and voice.
3. Check categories and tags that exist (`list_categories`, `list_tags`) before creating new ones.

## Creating

- `create_post` or `create_page` always makes a **draft**. Give a clear title, the body as blocks or HTML, and an excerpt of one or two sentences.
- Structure the body: a short opening paragraph, `h2` sections, short paragraphs, lists where they help. No `h1` in the body.
- Images: `upload_media`, then an image block with `alt` text that describes the picture.
- Assign one category and a few tags that already exist. Create a new term only when nothing fits.
- If an SEO plugin is active, set the SEO title (under 60 characters) and meta description (under 155 characters) with `set_seo_meta`.

## Publishing

- Publish only when the user asked for it. Otherwise leave the draft and give the `edit_link` for review.
- `publish_post` makes it live; with a future `date` it schedules it.
- After publishing, give the public link.

## Rewriting existing content

- Read it first with `get_blocks`. Change the blocks that need it with `update_block`; keep the rest.
- Do not change the slug of a published post: it breaks links.
