# Dev tests

Ad-hoc checks written while building the plugin. They are not part of the
plugin zip (`bin/build-zip.sh` only packs the PHP, `readme.txt`, `assets/` and
`includes/`) and there is no test runner. Each file prints `PASS`/`FAIL` lines.

## Run anywhere (no WordPress needed)

```bash
node dev-tests/sw.test.js assets/sw.js                      # offline service worker: slow site, site down, saved copy, online
php  dev-tests/sales-timeline-tally.php includes/sales.php  # cmb_sales_tally() 5-minute slots, refunds
node dev-tests/sales-timeline.test.js                       # sales page UI with a stubbed fetch (needs Playwright)
node dev-tests/menu-photos.test.js                          # conveyor belt and picture wall: sold out, missing photos, closed sign (needs Playwright)
node dev-tests/blackout.test.js                             # phone Closed button -> red closed sign / logo on the TVs and back (needs Playwright)
```

## Need a local WordPress site (not in the repo)

These ran against a throwaway local WordPress at `http://localhost:8080`
(PHP built-in server + SQLite or MySQL, installed with WP-CLI) with this plugin
active. That site and its Square catalog fixtures were lost when the old dev
container went away, so expect to rebuild them before these run again:

- Users: `admin`/`admin` (Administrator) and `staff`/`staff` (Menu Editor).
  `screens.test.js` uses an application password for `staff` (`APP_PASSWORD`).
- Screens published as `football-menu` and `football-photos`.
- `cmb-square-mock.php` as a must-use plugin. It intercepts every
  `connect.squareup*` request (`pre_http_request`) and answers from JSON
  fixture files (`$dir` at the top: catalog list pages, locations) plus a
  built-in set of orders. Token must be `test-token`. The option
  `cmb_dev_mutations` lets tests change the catalog between syncs
  (`price:<variation_id>=<cents>`, `remove:<item_id>`, `rename:<item_id>=<name>`).
- To make fixtures: read-only dump of `GET /v2/catalog/list?types=ITEM,CATEGORY,IMAGE`
  and `GET /v2/locations` from Square (or the Square connector), saved as JSON.
  The real Square ids in these tests were replaced with `TESTIDnn`
  placeholders (the repo is public); point them at ids in your fixtures.
- Paths like `/opt/node-tools/node_modules/playwright`, `/usr/bin/google-chrome`,
  `/home/claude/tools/vendor/bin/wp` and `/home/claude/cmb/dev/` were that
  container's. Swap in `require('playwright')` and your own paths.

| File | Checks |
| --- | --- |
| `test-sync.php` (`wp eval-file`) | Square sync rules: skip "Vol -", locations, hidden-by-default, variations split, overrides survive sync, removed/restored, local items, bad token |
| `manage.test.js` | Phone page: login redirect, switches, sold out, edit sheet, two phones in sync |
| `reorder.test.js` | Drag to reorder on the phone, order survives sync |
| `photo.test.js` | Landscape/portrait photo upload from the phone; each TV shape gets its photo |
| `screens.test.js` | Menu screen fits portrait and landscape, live update without reload, sold-out never resizes text |
| `fit.js`, `margin.js`, `fx.js` | Product photo shown whole above the name box; transitions don't repeat back to back |
| `sales.test.js` | Sales tally numbers, permissions |
| `nav.test.js` | The four phone pages with all three plugins active: login needed, Concessions Lead role, ☰ menu top left. Header of the file says how to run it |
