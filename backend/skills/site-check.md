---
name: site-check
title: Check the site after changes
description: Use after a batch of changes, a plugin or theme update, or when the user reports that something looks broken.
---
# Check the site after changes

1. **What changed.** `list_activity` shows recent AI actions, newest first. Read it to know what to check.
2. **Health.** `site_health` lists checks that need attention and pending updates. Compare with what it showed before, if you ran it earlier.
3. **Content.** For each post or page that was changed, `get_blocks` and confirm the structure is what was intended: no empty blocks, no duplicated sections, headings in order.
4. **Plugins and themes.** After an update, `list_plugins` or `list_themes` to confirm the new version and that the plugin is still active.
5. **Cache.** If the user does not see a change, `clear_cache`.

## If something is wrong

- Undo the specific action with `undo_action` and its `activity_id`. Undo the newest action first when several touched the same thing.
- If undo reports that the item was edited outside Nomi MCP afterwards, tell the user before using `force`: forcing overwrites their edit.
- Report plainly: what is broken, which action caused it, what you undid, and what still needs a person.
