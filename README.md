# Nomi MCP

Source code of [Nomi MCP](https://wordpress.org/plugins/nomimcp/), the WordPress plugin that lets AI apps such as Claude,
ChatGPT and Cursor work on a site over MCP, with every change logged and undoable. Version 0.0.2.

This repository is updated with every release. Please report problems in the
[support forum](https://wordpress.org/support/plugin/nomimcp/).

## Build

Needs PHP 8.0+ with Composer, Node.js 20+ and pnpm.

```bash
composer install --no-dev
pnpm install
pnpm build:free
```

`composer install` puts the PHP libraries in `vendor/`, and `pnpm build:free` builds the admin app from
`frontend/src` into `assets/`. The plugin is then ready to copy into `wp-content/plugins/nomimcp`.

## License

GPLv2 or later.
