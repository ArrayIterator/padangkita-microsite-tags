# Custom Microsite Tags for Padangkita Theme

Turns a tag archive or a page into a microsite with a block template builder, without changing its URL.

Templates are stored in dedicated database tables (`wp_pkmt_templates` and `wp_pkmt_template_revisions` with the site prefix), never in `wp_posts`. A template is rendered through a template override on the real tag archive, for example `/tag/stock-market/`. Width, container and breakpoints stay with the Padangkita theme.

The override only runs on a tag archive that has a published microsite template while the Padangkita theme is active. Draft templates stay invisible and can only be previewed by an administrator with a valid nonce; publishing activates the override, unpublishing returns the theme archive. Every template load, database query and block render is guarded: any failure falls back to the theme archive for visitors, logs the error, and shows a notice to administrators on the plugin screens. A broken preview shows a safe message instead of a fatal error.

## Features

- Admin menu: Microsite Tags, with Templates, Create from Tag, Tag Assignment and Settings.
- Automation: pick a tag and a preset to create a draft block template, for example Stock Market Analyst for the `stock-market` tag.
- WYSIWYG block builder with native drag and drop, desktop/tablet/mobile and dark/light preview. Editor markup and CSS match the frontend.
- Dedicated template tables with indexes for published-template lookup by tag, admin listing and revisions. One published template per tag is enforced in a transaction. Saving keeps revisions for rollback; rollback returns the template to draft.
- Uninstall keeps template data by default. Deleting tables on uninstall is an explicit opt-in in Settings.
- Blocks: Microsite Hero, Article List, Ticker, Disclaimer and Livescore.
- Livescore reads the ESPN public scoreboard server-side into `wp_pkmt_livescore_matches`, syncing only leagues used by published templates or admin preview, with lock, throttle, last-good fallback and cleanup. Visitors poll a cached REST endpoint; they never fetch ESPN directly. Club logos are cached once to uploads after validation, with initial-badge fallback.
- Every `pkmt/v1` REST endpoint requires a same-host Referer. Builder and search also require capability and nonce; public load-more and livescore require a short-lived HMAC token bound to the requested feature from a published microsite page, plus bot check and rate limits.
- Templates target a tag or a page (`target_type` + `target_id`, migrated from the legacy tag assignment). Published page templates appear as virtual templates in the Pages editor; draft and tag templates never do. Drafts stay preview-only.
- Article List sources a tag, can require a subtag, and supports lead + grid, grid, list with thumbnails and text list layouts, latest, Hot/Featured first and manual order, plus load more or page links.
- Articles are deduped across sections on the same archive.
- Ticker uses TradingView client-side after a click or marketing consent. No market data API key is stored or exposed.
- Only overrides while the Padangkita theme is active. Other themes keep their own tag archive.
- Per template display modes: header, footer and mobile drawer can each use the theme default, a custom microsite version, or be disabled. Custom header carries the microsite logo, a chosen WordPress menu and search. Custom footer carries logo, tagline and menu links.
- Per template color scheme: theme default, light, dark or custom background with an accent color, using theme palette tokens.
- Hero supports a full-bleed background photo with overlay and a microsite logo, while hero content stays inside the theme content width.
- Updates are checked against GitHub releases, following the TrayDigita Stack pattern.

## Requirements

- WordPress 6.5 or newer
- PHP 8.3 or newer
- Padangkita theme for the frontend override

## Development

```bash
php tests/run.php
node --check assets/js/blocks.js
node --check assets/js/frontend.js
node --check assets/js/builder.js
node --check assets/js/admin.js
php release.php
```

The release package is written to `releases/padangkita-microsite-tags-<version>.zip`.
