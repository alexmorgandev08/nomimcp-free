---
name: multilingual-read
title: Read a multilingual site
description: Use when asked about the languages, translations or untranslated content of a site that uses Polylang or WPML.
---
# Read a multilingual site

These tools read which languages the site has and which posts, pages and terms are translations of each other. None of them creates, links or changes a translation. When the user wants a translation made, say what is missing and where: the user makes it in Polylang or WPML.

1. `i18n_list_languages` shows the languages and the default one (`search` filters them; with WPML, `include_inactive` lists every language WPML offers, and hidden languages are marked).
2. `i18n_get_translations` for a post or page: its language, its translations in the other languages, and which languages are `missing`. With WPML it also gives the `original`, and marks a duplicate that still follows the original (`duplicate_of`).
3. To read a translation itself, use `get_post` or `get_blocks` with the `post_id` it gives.

Terms: `i18n_get_translations` with `term_id` and `taxonomy` shows a category's or tag's translations; `i18n_list_untranslated` with `taxonomy` lists the terms still missing in a language.

For a whole language, `i18n_list_untranslated` lists what is missing in it: published posts by default (`post_type` for pages or another type), or the statuses in `post_status` (`["any"]` for all). `source_language` checks content written in another language than the default, and when `more` is true, call again with `offset` for the next page. Report what is missing per language, with the counts and the links.
