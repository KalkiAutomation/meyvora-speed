# Meyvora Speed (Developer)

Performance Optimizer for Elementor & WooCommerce — development setup and build.

## Requirements

- PHP 8.0+
- WordPress 6.0+
- Node.js 18+ (for build only)

## Development

1. Clone or place the plugin in `wp-content/plugins/meyvora-speed`.
2. Install Node dependencies (for build):
   ```bash
   npm install
   ```
3. Run the build to create a distributable zip:
   ```bash
   npm run build
   ```
   Output:
   - `dist/meyvora-speed/` — plugin folder ready to deploy
   - `dist/meyvora-speed.zip` — zip for distribution or install

## Project structure

- `meyvora-speed.php` — Bootstrap; constants, activation/deactivation, load sequence.
- `includes/` — Core: main class, loader, options, sanitizer, module registry.
- `admin/` — Admin menu, pages, views, system info, tools.
- `modules/` — Toggleable optimization modules (emojis, embeds, heartbeat, etc.).
- `assets/` — CSS/JS for admin (and future frontend).
- `languages/` — Translation files.
- `premium/` — Scaffold for future premium features.

## Constants

- `MEYVORA_SPEED_CAPABILITY` — Capability required for admin (default: `manage_options`).
- `MEYVORA_SPEED_NONCE_ACTION` — Nonce action for admin forms and actions.

Use these for all admin actions and settings saves (nonce + capability checks).

## Build

- `npm run build` copies the plugin into `dist/meyvora-speed`, excluding paths in `.distignore`, then creates `dist/meyvora-speed.zip`.
- The zip contains only files needed to run the plugin (no dev tools, no developer README).

## Plugin readme

User-facing plugin description and changelog live in `readme.txt` (WordPress plugin readme format). That file is included in the zip.
