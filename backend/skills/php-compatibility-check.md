---
name: php-compatibility-check
title: Check PHP compatibility before an upgrade
description: Use before the server's PHP version is upgraded, or when a plugin or theme fails after an upgrade, to find code that will break.
---
# Check PHP compatibility before an upgrade

Most "site broke after the PHP upgrade" problems come from one old plugin or theme. Find it before the upgrade, not after.

## 1. Know the versions

- `site_health` (or `site_info`) gives the current PHP and WordPress versions.
- Ask which PHP version the host will move to. Hosts usually offer 8.2, 8.3 or 8.4.
- WordPress core itself supports current PHP versions; the risk is in plugins, themes and custom code.

## 2. Read what each plugin and theme promises

- `list_plugins` and `list_themes`: for each active one, note its version, when it was last updated, and its "Requires PHP" and "Tested up to" values when shown.
- Flag anything not updated for two years or more, anything abandoned, and anything whose "Requires PHP" is higher than the target.
- Updates usually fix compatibility: list the ones with an update available, and suggest updating them first (on a staging copy if the site has one).

## 3. Look for code that newer PHP rejects

Nomi MCP cannot read plugin or theme code. Give the user the flagged plugins and themes, and this list of what breaks, to check with their developer:

| PHP version | Breaks |
|---|---|
| 8.0 | `create_function()`, `each()`, curly-brace string offsets `$s{0}`, `money_format()`, required parameter after optional one |
| 8.1 | passing `null` to non-nullable internal function parameters (deprecation that fills logs), `FILTER_SANITIZE_STRING` |
| 8.2 | dynamic properties on classes without `#[AllowDynamicProperties]` (deprecation), `utf8_encode()`/`utf8_decode()` |
| 8.3 | `get_class()` / `get_parent_class()` without arguments (deprecation) |
| 8.4 | implicitly nullable parameter types `function f(Foo $x = null)` (deprecation), `E_STRICT` constant |

Deprecations do not break a site by themselves, but they fill the error log and become errors in the next major version.

## 4. Report

Give the user one short table: plugin or theme, current version, problem found, and the fix (update, replace, or ask the developer). Say clearly which ones are safe. Do not change the PHP version yourself; hosts do that in their control panel.

## After an upgrade went wrong

- The error log names the file. Ask the user to open `wp-content/debug.log` when debug logging is on, or the host's error log.
- The user switches the culprit off on the Plugins screen, or by renaming its folder, so the rest of the site works while it is fixed.
