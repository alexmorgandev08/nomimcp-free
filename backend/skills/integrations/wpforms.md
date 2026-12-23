---
name: wpforms-read
title: Read WPForms forms and entries
description: Use when asked about WPForms forms, their fields, notifications and confirmations, the field types available, or form entries.
---
# Read WPForms forms and entries

These tools read WPForms. None of them changes a form, a notification or an entry. When the user wants a change, say what to change and where: the user makes it in WPForms itself.

Start with `wpforms_check_setup`: the WPForms version, free or paid edition and licence, whether this site stores entries (paid versions only; the free one just emails them), how many forms there are and how many are in the trash, which field types are locked, and your WPForms permissions.

## Forms

- `wpforms_list_forms` lists forms, last changed first, with their shortcode and how many entries each has stored. `"status": "trash"` lists trashed forms; `search` looks in the title. It pages with `per_page` (max 100) and `page`, and returns `total`.
- `wpforms_get_form` reads one form: its fields with their IDs, the settings, the notifications (emails sent on submit) and the confirmations (what the visitor sees after submitting: a message, a page or a redirect).
- In notifications, WPForms writes field values as `{field_id="3"}`; `{admin_email}` and `{all_fields}` are smart tags.
- A form shows only where its shortcode is placed, such as in a `core/shortcode` block on a page.

## Field types

`wpforms_list_field_types` lists the field types this WPForms version has. `wpforms_get_field_type` explains one type: its name and group, whether this edition has it or it needs a higher licence, the settings it takes, and a field of that type copied from a form on this site when there is one.

## Entries

Entries are stored only by paid WPForms versions; with the free one these tools say so.

- `wpforms_list_entries` lists a form's entries, newest first. It filters by `status` (`active`, `spam`, `trash`, `partial`), `read`, `starred`, `search` (text in any answer) and `from` / `to` dates (YYYY-MM-DD, site time), and returns `total`. Lists give 50 at most per call; page through for more, and narrow down rather than reading everything.
- `wpforms_get_entry` reads one entry with every value; `include_notes` adds the notes your team wrote on it. The visitor's IP address and browser are not returned.
- Entries hold personal data. Read them for the task; do not copy them into posts, memories or skills, and do not show more of them than the task needs.
