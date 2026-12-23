---
name: create-skill
title: Create a skill
description: Use when the user wants a repeatable way of working saved for later conversations.
---
# Create a skill

A skill is a short manual for one kind of work on this site. Write one when the user corrects how you do something that will come up again, or asks for a procedure to be remembered.

## What makes a good skill

- **One job.** "Publish the weekly newsletter post", not "Everything about content".
- **A description that says when to use it**, in one sentence starting with "Use when". Other conversations decide from that sentence alone whether to read the skill.
- **Steps in order**, with the tool to call at each step.
- **The site's own rules**: names of categories to use, the template for a product page, words the owner does not want.
- **What to check at the end** and what to report back.
- Short. If it is longer than a page, split it.

## Saving

`save_skill` with `name` (lowercase with dashes), `title`, `description` and `content` in Markdown. Using the name of an existing custom skill updates it. A fact rather than a procedure belongs in `save_memory` instead.
