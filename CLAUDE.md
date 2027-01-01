# CLAUDE.md

Guide for any Claude session working on this repo. Read it all before changing
anything. User-facing docs are in `readme.txt` (shown in WordPress) and
`README.md`; this file is the "why" and the house rules.

## What this is

A WordPress plugin for a school sports concession stand (football and
basketball). It:

- pulls items and prices from **Square** (read-only) into WordPress,
- drives **TV menu boards**: Raspberry Pis running Chromium in kiosk mode, one
  fixed URL per TV, that update within ~5 s with no page reload and keep
  running offline,
- gives volunteers a **phone page** to flip items on/off the screens and mark
  them sold out,
- shows a **live sales tally** from Square orders.

Current venues: football has 2 vertical TVs (one menu, one photos/videos),
basketball has 2 horizontal TVs (same split). The TVs are **1920x1080**, not 4K.

## Working rules (from Bob, the owner)

- Bob is the only developer. **Commit and push straight to `main`. No pull
  requests, no feature branches.**
- **Pushing a version bump to `main` publishes a release** that every site
  offers under Dashboard > Updates (see "Releases"). Only bump when you mean
  to ship. Docs-only or test-only changes don't need a bump.
- When you ship, bump the version in **both** places in
  `concession-menu-board.php` (`Version:` header and `CMB_VERSION`) and add a
  short `== ... (x.y.z) ==` section at the end of `readme.txt` written for
  volunteers, not developers. Version history: 0.1.0 to 0.5.2 were zips
  uploaded by hand; 0.6.0 onward are GitHub releases. Patch bump for fixes,
  minor for features.
- Bob talks in plain terms ("make the headers bolder"). Reply in plain
  language with where to click in WordPress; he isn't a PHP developer.
- Nothing is ever written to Square. Keep it that way unless Bob explicitly
  asks; sold out is board-only by his decision.
- The repo is **public**. Never commit tokens, real Square ids, site URLs,
  user names or personal details. The Square token lives in WordPress
  (settings or `CMB_SQUARE_ACCESS_TOKEN` in wp-config.php), never in code.
- No build step, no Composer, no npm. Plain PHP 7.4+ and vanilla ES5-style
  JS (the Pis run whatever Chromium Raspberry Pi OS ships). Keep it that way.

## Releases and the WordPress updater

- `.github/workflows/release.yml` runs on every push to `main`. It reads the
  version from the plugin header and `CMB_VERSION`, **fails if they differ**,
  skips if a release `v<version>` already exists, otherwise lints PHP, runs
  `bin/build-zip.sh` and creates release `v<version>` with asset
  `concession-menu-board.zip`. So: same version = no release; new version =
  release.
- `.github/workflows/check.yml` lints PHP and builds the zip on every push.
- `includes/updater.php`: the header `Update URI: https://github.com/simbstrongsville/concession-menu-board`
  makes WordPress (5.8+) ask the `update_plugins_github.com` filter instead of
  wordpress.org. We answer from `GET /repos/<repo>/releases/latest`, cached
  6 h (1 h after an error) in the site transient `cmb_github_release`. The
  zip asset name must stay `concession-menu-board.zip` and the folder inside
  must stay `concession-menu-board/`, or WordPress installs it as a different
  plugin. The plugin row has a "Check for updates" link that clears both caches.
- Private-repo support exists (`CMB_GITHUB_TOKEN` in wp-config.php) but the
  repo is public, so sites need no token.
- The repo was renamed once (concessionmenuboard -> concession-menu-board,
  shipped as 0.6.1). If it's renamed again, update `CMB_GITHUB_REPO`, the
  `Update URI`/`Plugin URI` headers, and ship a release *before* the old name
  stops redirecting.
- Updating the plugin keeps all data (it's in the database). Upgrade-only work
  runs off version checks, not activation: roles re-install when
  `cmb_roles_version` != `CMB_VERSION`, rewrite rules flush when
  `cmb_rewrite_version` != `CMB_VERSION`. Add new one-time upgrade steps the
  same way.

## Layout

```
concession-menu-board.php   Header, constants, capabilities, requires, activation
includes/
  roles.php          Menu Editor + Concessions Lead roles; caps cmb_edit_menu / cmb_manage / cmb_view_sales
  post-types.php     cmb_item CPT + cmb_category taxonomy, cmb_get_item(), price format
  store.php          Change version (cmb_version) + bump hooks, menu payload, item CRUD,
                     merge sections, reorder, clear sold out
  square-client.php  Read-only Square HTTP client, settings defaults (cmb_settings())
  square-sync.php    Catalog -> items sync (hourly cron + on demand)
  rest.php           /wp-json/cmb/v1/* (version, menu, items, reorder, sold-out/reset, sync)
  screens.php        cmb_screen CPT, /menu-board/<slug>/ TV page, /screen/<slug> API, sw.js
  manage.php         /menu-board/ phone page, login redirect, shared ☰ nav (cmb_nav_boot)
  sales.php          /menu-board/sales/ tally page, /sales API
  updater.php        GitHub release updates
  admin.php          Item meta boxes, list columns, section merge/order, Settings page
  admin-screens.php  Screen editor box (type, sections, media, switches)
assets/
  display.js/.css    TV renderer (menu fit, slideshow, transitions, offline)
  sw.js              Service worker (served via PHP with the version substituted)
  manage.js/.css     Phone page
  sales.js/.css      Sales tally
  nav.js/.css        Shared ☰ menu for all the phone pages
  admin.js           wp-admin media pickers, color pickers
pi/                  Raspberry Pi start scripts (not in the plugin zip)
dev-tests/           Test scripts (not in the zip); see dev-tests/README.md
bin/build-zip.sh     Builds dist/concession-menu-board.zip
```

URLs: `/menu-board/` phone page, `/menu-board/sales/` tally,
`/menu-board/<screen-slug>/` a TV, `/menu-board/sw.js` the service worker.
The sales rule is registered before the screens' catch-all slug rule, so
**don't name a screen "sales" or "sw.js"**, and keep that ordering if you add
routes. Every page has a `?cmb_…=` fallback for sites without pretty links.

## Data model

- `cmb_item` (private CPT): one board line. Title = display name, excerpt =
  description, `menu_order` = order within its section, featured image =
  landscape screen photo. Meta, all `_cmb_`: `price_cents` ('' = no price),
  `sold_out`, `hidden`, `source` (square|local), `square_item_id`,
  `square_variation_id`, `square_name`, `square_price_cents`,
  `name_override`, `price_override`, `square_image_url`, `square_removed`,
  `image_portrait_id`.
- `cmb_category` (taxonomy): menu section. Term meta `cmb_order` (section
  order) and `cmb_square_category_id` (one or more; merging adds the source's
  ids to the target so future syncs land there).
- `cmb_screen` (private CPT): one per TV. Meta `_cmb_screen_type`
  (menu|media), `headline`, `section_ids`, `sold_out_mode` (mark|hide), `menu_photos`, `footer`,
  `media_ids`, `item_photos`, `slide_seconds`, `photo_captions`,
  `photo_prices`, `photo_zoom`, `transition`. Booleans default **on** unless
  stored as '0'.
- Options: `cmb_settings` (array, see defaults in `cmb_settings()`),
  `cmb_version`, `cmb_updated_at`, `cmb_last_sync`.
- Always change items through `cmb_update_item()` / `cmb_create_local_item()`
  / `cmb_remove_item()` so override flags and version bumps stay right.

## Live updates (how the TVs change without reloading)

- Any change that affects a screen bumps option `cmb_version`
  (`<unix time>-<random>`), via hooks in `store.php` on item save, `_cmb_*`
  and `_thumbnail_id` meta changes, term changes, and screen saves.
- Bulk work wraps itself in `cmb_suspend_bumps()` / `cmb_resume_bumps()` so a
  sync or reorder bumps once at the end. If you add a new kind of change that
  should reach the TVs, make sure it bumps.
- TVs poll `GET /cmb/v1/version` every 5 s (tiny) and fetch
  `GET /cmb/v1/screen/<slug>` only when it changes, then re-render in place.
  The phone page polls the same way. All these responses send no-store
  headers; caching plugins must exclude `/menu-board/` and `/wp-json/cmb/`.
- If the screen payload's `asset_version` (= `CMB_VERSION`) differs from the
  loaded page, the TV reloads itself to pick up new JS/CSS. So **every
  release reaches the TVs automatically** within seconds once the site
  updates. There's also a 4 AM daily reload when online.

## Offline failsafe (important; Bob asked for it up front)

- `display.js` keeps the last payload in localStorage and photos/videos in
  the Cache API (`cmb-media`). On start it picks whichever is newer, boot data
  or stored.
- `sw.js` (served from `/menu-board/sw.js` with `Service-Worker-Allowed`):
  screen pages are network-first with a 6 s timeout, saved in `cmb-pages`
  (unversioned, so plugin updates don't wipe it; this was the 0.5.2 bug).
  If the network is slow and nothing is saved it keeps waiting rather than
  showing black; with no network and nothing saved it serves a "Connecting to
  the menu…" page that retries every 5 s. Plugin CSS/JS are cache-first in
  `cmb-shell-<version>`.
- Needs https and Chromium **not** in incognito/guest mode.
- An orange dot bottom-right means offline for more than 15 s.

## Menu screen layout rules (all requested by Bob, keep them)

- Three equal panels: columns on landscape, rows on portrait. With more than
  3 sections, neighbours share a panel (`groupSections`). Portrait rows can
  flow into 2 columns.
- Text auto-sizes (binary search in `fit()`) to the largest size that fits
  with names and prices on one line. **Sizing ignores sold-out labels**, so
  marking something sold out never resizes the board. SOLD OUT replaces the
  price and a long crossed-out name truncates with "…".
- Tight rows, subtle alternating stripes, no dotted leaders, bold section
  headers with a thick underline (extra weight via text-stroke so it holds
  on the Pi's fonts), logo at the top (doubled in 0.3.7), optional "We
  accept" payment bar as plain text with • separators.
- Colors and logo come from Settings (`brand_*`); defaults are the stand's
  green (`#10261a` / `#2a5335`) and white.

## Pictures on a menu screen (0.13.0, Bob's request)

- Screen meta `_cmb_menu_photos`: '' (default) | `belt` | `wall`, "Pictures" in
  the screen editor. Bob picked the belt from three mockups. Meant for
  Food + Drinks on one TV (belt) and Candy on the other (wall).
- Belt: white tiles with only the picture, no name or price (0.13.1, Bob's request); sections are mixed so food
  and drinks alternate. One CSS transform on a repeated strip; it picks up at
  the same spot after a re-render. `TILE` in display.js must match
  `.cmb-belt-tile` in display.css. Horizontal TVs give a long section extra
  columns (`columnSplits()`), only with the belt.
- Wall: all pictures at once, in the row count that makes them biggest, below the
  list on vertical TVs. It stands still: the highlight that stepped through the
  items was removed in 0.13.3 at Bob's request. Don't bring it back.
- No logo or headline on these screens (0.13.2, Bob's request): a footer
  at the very bottom, split over the two TVs: the `footer_message` setting on the
  belt screen (0.13.4: twice as tall, logo at both ends, two lines on vertical
  TVs), one "We accept" line on the wall screen. Screen meta
  `_cmb_footer` ('' = by layout, `message`, `payment`) swaps them. `fitFooter()`
  sizes it. Plain menu screens keep the logo on top and the payment bar.
- Sold-out items and items with no photo are never pictured. With nothing to
  picture the plain menu shows. Photos use `image_tile` (1024 px at most for uploads).
- `prefetchMedia()` keeps the photos of other screens saved in the same
  browser, since two TVs share one Pi.

## Photo screens

- Slides = chosen Media Library photos/videos, plus (switch "Item photos")
  menu item photos for items that are on the board and not sold out.
- Item photo choice: per-item landscape (featured image) or portrait
  (`_cmb_image_portrait_id`) matching the TV's shape, else the other one,
  else the Square image. Full-size originals, not WordPress's `-scaled` copy.
- Product photos are shown **whole, never cropped**, on a **white**
  background, with the green name box (switches "Name" and "Show price with
  name") *below* the photo. Their slow zoom grows 90% -> 100%. Uploaded media
  photos zoom ~12% toward a varying point ("Motion" switch). Videos aren't
  zoomed; they autoplay muted, play to the end, and are skipped if they don't
  start within 15 s. Use MP4 (H.264) 1080p.
- Transitions: random mix (never the same twice in a row) or one fixed of
  fade/slide/zoom/wipe, per screen. A 50 px border was tried and removed at
  Bob's request; don't bring it back.

## Square

- Settings: token (better in wp-config.php as `CMB_SQUARE_ACCESS_TOKEN`),
  environment, locations, board categories, skip patterns (default
  `Vol -` / `Vol-`: volunteer comp items), hourly auto-sync.
- Scopes needed: ITEMS_READ, MERCHANT_PROFILE_READ, ORDERS_READ. API version
  pinned in `CMB_SQUARE_API_VERSION`; bump it deliberately and re-test.
- The Square account mixes concessions with memberships, raffles, pies etc.
  That's why sync is filtered by location (the stand's locations are ticked
  in Settings) and why only "board categories" start visible; everything
  else imports hidden, ready to switch on.
- Sync rules (`square-sync.php` header has the full list): one line per
  variation, keyed by variation id; "Name (Variation)" unless it's the only
  one or "Regular". Square owns name/price until edited locally (override
  flags; "Go back to the Square name/price" resets). Sold out, hidden, order
  and section are always local. Items gone from Square are flagged
  `square_removed` (not deleted) and come back if they reappear. A trashed
  Square item is restored but kept hidden. Sync takes a 5-min transient lock.
- Removing a Square item from the board hides it (the next sync would bring
  it back otherwise); removing a local item deletes it.
- Sales tally: `POST /v2/orders/search` for COMPLETED orders closed that day
  in the first chosen location's time zone, at most 10 locations (the
  board's, else all active). Cash / card (before tips) / other / tips /
  refunds / total, per-product counts, and 5-minute slots per product for the
  timeline. Cached 15 s for today, 5 min for past days. There's no location
  picker on purpose (0.7.0).
- A Square MCP connector may be attached to the project; use it read-only to
  inspect the real catalog or orders when debugging. Don't write to Square.

## Access

- Menu Editor role (`cmb_menu_editor`): `read`, `upload_files`,
  `cmb_edit_menu`. Lands on `/menu-board/` after login, no admin bar, can't
  reach the rest of wp-admin. Editors get `cmb_edit_menu`; Administrators get
  all three caps.
- Sales: admins always; Menu Editors only if "Menu Editors can see sales" is
  ticked (granted through a `user_has_cap` filter). Always behind a login: the
  no-login `?key=` link was removed in 0.12.0 (Bob's request). Don't bring it back.
- **Concessions Lead** role (`cmb_concessions_lead`, 0.12.0, Bob's request: "a
  special group for logins"): the concessions head and assistant, the only
  users of the phone pages. Menu Editor caps + `cmb_view_sales`, plus
  `vsu_checkin` (volunteer-signup) and `cinv_use` (concession-inventory).
  Lands on `/menu-board/`.
- Closed screens ("blackout", 0.9.0): option `cmb_blackout` ('1' = on), set via
  `cmb_set_blackout()` / `POST /cmb/v1/blackout {on}` (cmb_edit_menu), which
  bumps the version. The screen payload carries `blackout`; `display.js`
  (`renderClosed()`) stops the slideshow and shows, since 0.10.0 at Bob's
  request: menu TVs the "closed" picture (`brand.closed_image`: Settings
  `closed_image_id`, else the bundled `assets/closed-sign.webp`, 0.11.0) as
  large as fits on black; photo TVs the logo the same way. With no picture,
  the 0.10.0 red text sign (`fitClosed()`), also used if the picture fails to
  load. Both pictures are kept in the `cmb-media` cache for offline, but the
  `<img>` uses the plain URL (the SW serves the saved copy): a blob from
  `mediaUrl()` is empty for a cross-origin/CDN picture (opaque response),
  which was the 0.11.0 "TVs went black" bug fixed in 0.11.2. The phone page's red footer button ("Show "Closed" on
  the screens" / "Show the menu again") toggles it, confirm only when closing.
- The phone pages share one ☰ menu, top left (0.12.0, Bob's request; it was ⋯
  on the right): `nav.js`, `cmb_nav_boot()`: signed-in user, Menu board, Sales
  tally, Volunteer check-in, Inventory, Log out. Sync, screens and settings
  live only in wp-admin (0.8.0 removed them from the phone). Filter
  `cmb_nav_links` lets other plugins add items; volunteer-signup and
  concession-inventory do, and print the button with `cmb_nav_button()` /
  `CMBNav.button()`. They check `function_exists( 'cmb_nav_button' )`, so keep
  that name.

## Raspberry Pi setup

- Each Pi: Raspberry Pi OS desktop, Chromium kiosk, screen rotation set in
  the Pi's Screen Configuration (not on the TV), screen blanking off.
- Bob's Pi is **LXDE/X11, one Pi driving two monitors**, each started by its
  own script (`~/scripts/start_chromium-monitor1.sh` / `…monitor2.sh`). The
  working setup: `pi/wait-for-menu.sh <screen URL>` on the line before
  chromium in each script, and chromium pointed **directly** at the https
  screen URL.
- `pi/wait-for-menu.sh` polls `/wp-json/cmb/v1/version` until the site
  answers. First boot ever it waits forever (no offline copy yet); after that
  (marker `~/.cache/menu-start-ok`) it gives up after 60 s and lets Chromium
  run from the offline copy.
- `pi/menu-start.sh` does the same and then execs chromium with the kiosk
  flags; for labwc/Wayland or single-screen Pis.
- `pi/menu-start.html` (a `file://` start page that redirects to the site) is
  **superseded**: on the Pi, Chromium often drew a black window after jumping
  from `file://` to the site until a manual reload. Don't go back to it.
- Kiosk flags in use: `--kiosk --noerrdialogs --disable-infobars
  --no-first-run --disable-session-crashed-bubble --hide-crash-restore-bubble
  --password-store=basic --autoplay-policy=no-user-gesture-required`. Never
  `--incognito`/`--guest`.
- A longer Pi setup guide for Bob exists as a Claude Doc titled "Raspberry Pi
  menu board setup" (it still describes `menu-start.html` for step 3; the
  scripts above are what actually runs).

## Testing before you push

1. `find . -name '*.php' -print0 | xargs -0 -n1 php -l`
2. `bin/build-zip.sh` and check the zip has `concession-menu-board/` at its root.
3. The standalone tests in `dev-tests/README.md` (service worker, sales tally,
   sales page UI).
4. For anything visual or end-to-end, stand up a local WordPress
   (WP-CLI + PHP built-in server), activate the plugin, load
   `dev-tests/cmb-square-mock.php` as a mu-plugin, and check in Playwright
   at 1920x1080 and 1080x1920. Screenshot changes for Bob; he decides from
   screenshots. The old local site is gone, so see `dev-tests/README.md` for
   how it was set up.
5. After a release, confirm the workflow made `v<version>` with the zip:
   `gh api repos/simbstrongsville/concession-menu-board/releases/latest`.

