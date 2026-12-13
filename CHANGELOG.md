# Changelog

## 0.2.3

- Livescore falls back to the SportScore public API when ESPN rejects the server request, filtering by mapped competition slug and seeding fixtures from standings and team schedules when the live list has no matches for the league.
- SportScore rows are stored in the same livescore table with visible Powered by SportScore attribution, cached club logos from the approved image host, throttled seeding and last-good fallback.

## 0.2.2

- Livescore sync lock uses an atomic option instead of a non-existent transient function, so ESPN sync runs on real WordPress.
- Updater only offers a release newer than the installed version and clears stale same-version update entries.
- Sample livescore preview is clearly labelled when live scores cannot be loaded yet.

## 0.2.1

- Draft preview now syncs the selected livescore league before rendering, even when the table is empty and a recent sync attempt is throttled.
- ESPN sync fetches yesterday, today and tomorrow in the site timezone so matches around midnight are not missed.
- Live mode falls back to today's fixtures and results with a clear notice when nothing is live; today mode falls back to upcoming fixtures or latest results.
- Football hub preset contains one livescore block, the editor prevents adding a second one, and duplicate league/mode blocks render once.

## 0.2.0

- Livescore block with league picker, live/today/upcoming/results modes, capped matches and refresh polling.
- ESPN public scoreboard sync server-side into a dedicated indexed livescore table, only for leagues used by published templates or admin preview, with lock, throttle, last-good fallback and 30-day cleanup.
- Club logos are cached once to uploads for teams in used leagues after host, content-type and size validation; missing logos fall back to initial badges.
- Strict REST guard for every pkmt/v1 endpoint: same-host Referer, admin capability and nonce for builder/search, short-lived HMAC tokens bound to the requested feature for public load-more and livescore, published microsite page check, bot check and per-IP rate limits. No admin-ajax.
- Templates can target a tag or a page. Published page templates also appear as virtual templates in the Pages editor; draft and tag templates never do. Draft page templates stay preview-only and unpublishing falls back to the theme page.
- Football preset, Indonesian translations and script translations.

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
