# Changelog

## 0.1.1

- Article queries are capped, ID-only and cached; cache invalidates when posts or tags change.
- Load more is capped per request and pagination links are windowed.
- Tag, subtag and manual article pickers use bundled Select2 with AJAX search capped at 20 results.
- Create, assignment and settings screens no longer load or render the full tag list.
- GitHub auto-updates are enabled by default for this plugin, with a settings toggle.
- Settings only contains updates and uninstall data; ticker symbols and disclaimer live in their blocks and presets.

## 0.1.0

- Microsite tag template override on the real tag archive URL.
- Block builder with hero, article list, ticker and disclaimer blocks.
- Create from Tag automation with the Stock Market Analyst preset.
- Draft preview with capability and nonce, publish to activate, unpublish to return to the theme archive.
- Dedicated template and revision tables with lookup indexes; no templates in wp_posts.
- Guarded template loader: database, block and query failures fall back to the theme archive, with an admin notice and a safe preview message.
- GitHub release updater.
