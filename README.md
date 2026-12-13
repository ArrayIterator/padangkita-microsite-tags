# Custom Microsite Tags for Padangkita Theme

Turns a tag archive into a microsite with a block template builder, without changing the tag URL.

A template is stored as blocks and rendered through a template override on the real tag archive, for example `/tag/stock-market/`. Width, container and breakpoints stay with the Padangkita theme. Draft templates stay invisible; publishing a template activates the override, unpublishing returns the theme archive.

## Features

- Admin menu: Microsite Tags, with Templates, Create from Tag, Tag Assignment and Settings.
- Automation: pick a tag and a preset to create a draft block template, for example Stock Market Analyst for the `stock-market` tag.
- WYSIWYG block builder with native drag and drop. Editor markup and CSS match the frontend.
- Blocks: Microsite Hero, Article List, Ticker and Disclaimer.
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
php release.php
```

The release package is written to `releases/padangkita-microsite-tags-<version>.zip`.
