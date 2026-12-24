=== Nomi MCP ===
Contributors: alexmorgandev
Tags: mcp, ai, claude, chatgpt, abilities
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let Claude, ChatGPT, Cursor and other AI apps manage your site over MCP. Every change is logged and can be undone in one click.

== Description ==

Nomi MCP turns your WordPress site into an MCP server, so AI apps can write posts, moderate comments, fix alt text, improve SEO and more, while you stay in control.

**Safe by default**

* Posts and pages are always created as drafts. Publishing is a separate tool with its own permission.
* Nothing is deleted permanently: deleting means moving to the trash.
* Every AI app acts as a real WordPress user and can never do more than that user's role allows.
* Choose what AI apps may do: Read only, Content editor, or Content and design. Each connected app can be limited further.
* Switch every tool on or off, or switch off all AI access with one switch.
* Read Mode: AI apps can look but not change anything, whatever their preset. In Read Mode administrators' apps can still read deeply: the database schema, options, and any post, term, user or comment.
* Limits: at most a set number of tool calls and changes a minute per connected app.

**Every change can be undone**

* An Overview page with connected apps, this week's AI actions and recent changes.
* The Activity page lists everything AI apps did, with who, when, which app and what was sent.
* The Snapshots page shows every change that can still be undone, and exactly what undo puts back.
* Undo any change in one click, or undo everything AI apps did today.
* If someone edited the same post afterwards, Nomi MCP warns you before overwriting their work.

**Connecting AI apps**

* Claude.ai, ChatGPT and Cursor connect with a sign-in screen (OAuth 2.1 with PKCE). No keys to copy.
* Claude Desktop and Claude Code connect with an Application Password and a ready-made configuration.
* A built-in connection check finds the usual problems (HTTPS, permalinks, a server that drops the Authorization header, unreachable discovery addresses) and fixes the ones it can with one click.
* It recognises hosts, firewalls and security plugins that are known to block AI apps (Cloudflare, Sucuri, WP Engine, Kinsta, SiteGround, Wordfence and others) and says what to allow.
* Page caches are cleared when AI access is switched on or off, so AI apps never get an outdated sign-in address.

**Edits blocks the way the editor does**

* AI apps read and change content block by block: insert, update, move and remove blocks, use patterns, and edit templates, template parts, navigation and global styles of block themes. Custom CSS stays in your hands: AI apps cannot add or change it.
* Blocks are written on the server in the exact form the block editor saves, so nothing shows up as a broken block and nobody has to keep an editor tab open.

**Keeps secrets secret**

* Passwords, password hashes, API keys, tokens and the keys in wp-config.php are replaced with [redacted] before a result reaches an AI app or the activity log.

**Knows your site**

* Write instructions once; every AI app reads them at the start of a conversation.
* Skills: step-by-step guidance for kinds of work, built in and your own, also offered as MCP prompts. Upload your own as Markdown files.
* Memory: AI apps save preferences, decisions and project notes for later conversations. You can read and delete them.
* Design system: your colours, fonts and rules, checked for readable contrast, so every page looks like your site.
* Design ownership: choose whether the design system, the page builder or the theme decides colours and fonts, so AI apps never set them in two places.

**SEO built in**

* SEO title, description, focus keyword, canonical and noindex for Yoast SEO, Rank Math, SEOPress and All in One SEO, one page at a time or 50 at once.
* Site-wide SEO audit, broken link finder and content inventory, with or without an SEO plugin.
* Schema: see the structured data a page really outputs, set the schema type and fields in Rank Math and SEOPress Pro, and add your own JSON-LD blocks on any site.
* Redirects in Rank Math, Yoast SEO Premium, SEOPress Pro and All in One SEO Pro.

**Chat in the dashboard**

* Talk to an assistant inside wp-admin, using the AI provider connected in WordPress 7.0+. Same tools, same permissions, same undo.
* Choose the model, attach images, PDFs and text files, edit a message and continue from there, and go back to earlier conversations.
* Live preview: the page you are working on next to the chat, reloaded after every change.

**Tools**

About 80 tools for posts, pages, blocks, patterns, templates, global styles, media, categories and tags, comments, menus, users, plugins and themes (read only), site health, cache, SEO, knowledge, and the activity log.

**Read your other plugins**

When one of these is active, AI apps can read it. These tools only read; they change nothing.

* WooCommerce: products and variations, categories, tags and attributes, orders, customers, coupons, store settings, and sales and stock reports.
* Elementor: pages element by element, widgets, templates, global colours, fonts, classes and variables.
* Contact Form 7, WPForms and Fluent Forms: forms, their fields and settings, and, where the plugin stores them, entries.
* Advanced Custom Fields and Meta Box: field groups, field values, and the post types and taxonomies they register.
* Polylang and WPML: languages, translation links and untranslated content.
* Astra: the colour palette and page headers. Tools for a plugin load only while that plugin is active. Tools that other plugins register with the WordPress Abilities API can be added too; this is off until you switch it on.

Built on the WordPress Abilities API and the official [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/), which comes with Nomi MCP. Nothing else needs to be installed. If the MCP Adapter plugin is installed too, Nomi MCP uses it.

== External services ==

Nomi MCP runs on your own site and has no service of its own. It contacts other servers only in these cases:

* **Signing in an AI app.** An AI app can identify itself with a client metadata document, an address on the app maker's own server (for example claude.ai or chatgpt.com). When the app connects, your site downloads that document to read the app's name and sign-in addresses. Only a normal web request is sent, with no data about your site or its users. The document is kept for a short time, so it is not downloaded on every request. The app maker's own terms and privacy policy apply, for example [Anthropic](https://www.anthropic.com/legal/privacy) or [OpenAI](https://openai.com/policies/privacy-policy/).
* **Checking for broken links.** When an AI app runs the `find_broken_links` tool, your site checks the external links in your content with a short request to each linked site, at most 40 links each time. Only the link's address is requested.
* **The dashboard chat.** When you use the chat in wp-admin, your messages, attached files and the results of the tools it runs are sent to the AI provider that you connected in WordPress (Settings → Connectors). Nomi MCP sends them through WordPress's own AI client and does not choose the provider. That provider's terms and privacy policy apply.

AI apps that you connect, such as Claude or ChatGPT, call your site. What they do with the content that they read is covered by their own terms.

== Source code ==

The admin screens are a React app. The files in `assets/` are built from TypeScript sources, which are public at [github.com/alexmorgandev08/nomimcp-free](https://github.com/alexmorgandev08/nomimcp-free) together with the rest of the plugin's code. The README there explains how to build the plugin: install Composer, Node.js 20 or newer and pnpm, then run `composer install --no-dev`, `pnpm install` and `pnpm build:free`.

== Installation ==

1. Install and activate Nomi MCP.
2. Go to **Nomi MCP → Connect**.
3. For Claude.ai, ChatGPT or Cursor: copy the MCP server address into the app, then sign in to your site when asked.
4. For Claude Desktop or Claude Code: choose the app, choose what it may do, and click **Create password and show configuration**.

== Frequently Asked Questions ==

= Does this plugin send my data anywhere? =

Not to us: Nomi MCP runs on your own site and has no service of its own. Data leaves your site only when you use these features:

* **AI apps you connect.** The results of the tools they call go to that app, for example Claude or ChatGPT.
* **The dashboard chat.** Your messages, attached files and the results of the tools it runs go to the AI provider you connected in WordPress.
* **Signing in an AI app.** Your site may download the app's public description from the app maker's server. No data about your site is sent.
* **Checking for broken links.** If an AI app is asked to check external links, your site requests those addresses.

The plugin also makes requests to your own site, to check that AI apps can reach it. The "External services" section above has the details.

= Can an AI app delete my content? =

Not permanently. Posts, pages and comments go to the trash. Every change is logged and can be undone from the Activity page.

= Can an AI app run PHP or change files? =

No. Nomi MCP has no tool that runs PHP or WP-CLI, writes to the database directly, or installs, updates or changes plugins and themes. WordPress removes scripts, custom CSS and other unsafe code from what an AI app writes, even when the app is connected as an administrator.

= Claude.ai or ChatGPT cannot connect. What now? =

Open **Nomi MCP → Connect** and look at the connection check. Claude.ai and ChatGPT need a site with HTTPS that is reachable from the internet, and Claude.ai needs the standard HTTPS port.

= Which ChatGPT plans work? =

ChatGPT lets Business, Enterprise and Edu workspaces add their own MCP servers. On Pro, custom servers are read-only.

= How long is the activity history kept? =

7 days.

== Screenshots ==

1. Connect: the server address, setup for each AI app and the connection check.
2. Permissions: what AI apps may do, Read Mode and hidden secrets.
3. Activity: everything AI apps did, with one-click undo.

== Changelog ==

= 0.0.2 =
* Nomi MCP now comes with the MCP Adapter: nothing else needs to be installed. If the MCP Adapter plugin is installed, Nomi MCP uses it.
* Deactivating Nomi MCP revokes the Application Passwords made on its Connect page, and uninstalling also removes saved skills, memories and design systems.
* The Overview counts abilities of other plugins only while they are offered to AI apps.

= 0.0.1 =
* First release on WordPress.org.
* Connect Claude.ai and ChatGPT in one click, with setup guides for Claude Desktop, Claude Code, Cursor, VS Code and Gemini CLI.
* About 80 tools for content, blocks, the site editor, media, comments, menus, SEO and site health, each with undo.
* Read WooCommerce, Elementor, Contact Form 7, WPForms, Fluent Forms, Advanced Custom Fields, Meta Box, Polylang, WPML and Astra.
* Presets, Read Mode, rate limits and hidden secrets; an activity log with undo; a chat in wp-admin; skills, memory and design systems; a Network page on multisite.
