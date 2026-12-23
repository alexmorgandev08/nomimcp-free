---
name: fluent-forms-read
title: Read Fluent Forms forms and entries
description: Use when asked about Fluent Forms forms, their fields, settings, confirmation and notifications, the field types available, form entries, drafts, quizzes, integrations or payments.
---
# Read Fluent Forms forms and entries

These tools read Fluent Forms. None of them changes a form, a setting, a notification or an entry. When the user wants a change, say what to change and where: the user makes it in Fluent Forms itself.

Start with `fluentform_check_setup`: the Fluent Forms and Fluent Forms Pro versions, which Pro features work here (payments, quiz, drafts, file uploads, conversational forms, PDF), the integration modules switched on, how many forms and entries there are, and your Fluent Forms permissions.

## Forms

- `fluentform_list_forms` lists forms, newest first, with their status (`published` or `unpublished`), shortcode and number of entries. It filters by `search` (title) and `status`, pages with `per_page` (max 200) and `page`, and returns `total`.
- `fluentform_get_form` reads one form's fields: element, name, label, whether it is required, placeholder and options. `raw: true` also returns Fluent Forms' full field definition.
- Fields are named, not numbered: entries, notifications and show/hide rules refer to them by name.
- `fluentform_get_settings` reads a form's settings: the confirmation (what the visitor sees after submitting: a message, a page or a redirect), restrictions, schedule, entry limits and layout.
- `fluentform_list_notifications` lists the emails a form sends on submit. Fluent Forms writes field values as `{inputs.email}`; `{wp.admin_email}` and `{all_data}` are smart codes.
- A form shows only where its shortcode is placed, such as in a `core/shortcode` block on a page.

## Field types

`fluentform_list_field_types` lists Fluent Forms' field elements and which ones need Fluent Forms Pro. `fluentform_get_field_type` explains one element (such as `address`, `input_file` or `phone`): its group, whether this site can use it, the settings it takes and a full definition, from Fluent Forms itself or copied from a form on this site.

## Moving or comparing forms

`fluentform_get_form_canonical` reads a form in a plugin-neutral shape: fields with common types, choices, validation and show/hide rules, the first active notification as `mail_config` and the others as `notifications`, and the confirmation message. Tell the user what its `warnings` list (payments, steps, spam checks, routing, quizzes, integrations) before they rebuild the form in another plugin.

## Entries

- `fluentform_list_entries` lists a form's entries, newest first, with the total. It filters by `status` (`unread`, `read`, `spam`, `trashed`; by default all but trashed), `starred`, `payment_status`, `search` (text in any answer) and `from` / `to` dates (YYYY-MM-DD). Lists give 50 at most per call; page through for more, and narrow down rather than reading everything.
- `fluentform_get_entry` reads one entry with every value.
- `fluentform_export_entries` copies entries out in batches of up to 100, oldest first, as rows or as CSV with the field labels as headers. It takes the same filters, `fields` to keep only some answers and `max_chars` to shorten long ones. Pass `next_after_id` back as `after_id` until it is null.
- Entries hold personal data. Read them for the task; do not copy them into posts, memories or skills, and do not show more of them than the task needs. Export only what the user asks for, and share it only with the people they name.

## With Fluent Forms Pro

- `fluentform_list_drafts`: forms visitors saved to finish later. `with_values: true` also returns what they typed in; ask for it only when the task needs it.
- `fluentform_get_quiz`: a quiz form's questions, correct answers and points; `report: true` scores the latest entries.
- `fluentform_list_integrations`: where a form's entries are sent (Mailchimp, webhooks, Google Sheets, CRMs). Keys and full URLs are left out; feeds are changed in Fluent Forms > Settings & Integrations.
- `fluentform_list_payments` lists payments or subscriptions (`kind`) and filters by `form_id`, `entry_id` and `status`; `fluentform_get_payment` reads one, and a subscription with its payments. They only read: refunds and cancellations are made in the payment service. Payment totals are usually in cents.
