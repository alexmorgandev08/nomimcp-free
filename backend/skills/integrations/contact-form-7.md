---
name: contact-form-7-read
title: Read Contact Form 7 forms
description: Use when asked about Contact Form 7 forms: which forms the site has, their fields, where their mail goes, their messages, or which form tags a template can use.
---
# Read Contact Form 7 forms

These tools read Contact Form 7. None of them creates, changes, trashes or restores a form. When the user wants a change, say what to change and where: the user makes it in Contact Form 7 (Contact > Contact Forms).

Start with `cf7_check_setup`: version, form counts (and how many are in the trash), whether Flamingo keeps messages, whether reCAPTCHA or Turnstile keys are set (only whether they are set, never the keys), whether WPML or Polylang are active (they keep a copy of a form per language), and your Contact Form 7 permissions.

## Forms

- `cf7_list_forms` lists forms with the shortcode that shows each one. It filters by `status` (`active`, `trash`, `any`), `search` (title) and `locale` (such as `de_DE`), pages with `per_page` (max 100) and `page`, and returns `total`.
- `cf7_get_form` reads one form: its template, the fields with their names and whether they are required, `mail` and `mail_2` (the second mail, such as an autoresponder), `messages`, `additional_settings`, language, status and shortcode.
- A form shows on a page through its shortcode in a `core/shortcode` block. A trashed form's shortcode shows an error instead of the form.

## Templates

A template is written in Contact Form 7's own syntax. Each field is a tag: `[text* your-name]` (the `*` makes it required), `[email* your-email]`, `[textarea your-message]`, `[select topic "Sales" "Support"]`, `[submit "Send"]`. In `mail`, the same names in brackets stand for the answers: `"body": "From: [your-name]\n\n[your-message]"`. `cf7_list_tag_types` lists every tag with its options and an example (pass `type` for one tag); tags added by add-ons are listed by name. Read it when explaining a template or suggesting one.

## Messages

Contact Form 7 keeps no copy of what visitors send: messages are only emailed. The Flamingo plugin can keep them; `cf7_check_setup` says whether it is active. No tool here reads messages.

Mail settings hold personal data such as recipient addresses. Use them for the task, do not copy them elsewhere, and do not show more of them than the task needs. Check a recipient address with the user rather than assume it is right.
