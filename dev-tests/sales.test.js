const { chromium } = require('/opt/node-tools/node_modules/playwright');
const { execSync } = require('child_process');
const WP = '/home/claude/tools/vendor/bin/wp --allow-root --path=/home/claude/wpcore/wp';
const wp = c => execSync(`${WP} ${c} 2>/dev/null`).toString().trim();
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
async function login(b, user, vp) {
  const ctx = await b.newContext({ viewport: vp || { width: 1366, height: 900 } });
  const p = await ctx.newPage();
  await p.goto('http://localhost:8080/wp-login.php');
  await p.fill('#user_login', user); await p.fill('#user_pass', user); await p.click('#wp-submit');
  await p.waitForLoadState('networkidle');
  return p;
}
(async () => {
  const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  wp('eval \'$s=get_option("cmb_settings"); $s["sales_for_editors"]=0; update_option("cmb_settings",$s);\'');
  wp('eval \'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \\"%cmb_sales_%\\"");\'');
  // Admin, computer.
  const p = await login(b, 'admin');
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto('http://localhost:8080/menu-board/sales/');
  await p.waitForSelector('.tile.grand');
  const tiles = await p.$$eval('.tile', ts => Object.fromEntries(ts.map(t => [t.querySelector('.tile-label').textContent, t.querySelector('.tile-value').textContent])));
  console.log(JSON.stringify(tiles));
  ok(tiles['Sales'] === '7' && tiles['Items sold'] === '13', 'sale and item counts');
  ok(tiles['Cash'] === '$18.00' && tiles['Credit card'] === '$20.00' && tiles['Tips'] === '$1.50' && tiles['Other'] === '$5.00' && tiles['Refunds'] === '−$2.00' && tiles['Grand total'] === '$42.50', 'money tiles');
  const rows = await p.$$eval('.items li', ls => ls.map(l => l.querySelector('.name').textContent + '=' + l.querySelector('.qty').textContent));
  ok(rows[0] === 'Hotdog=3' && rows.includes('Fresh Popcorn=2'), 'products with board names: ' + rows.join(', '));
  ok(await p.inputValue('input[type=date]') === wp('eval \'echo (new DateTime("now", new DateTimeZone("America/New_York")))->format("Y-m-d");\''), 'defaults to today');
  ok(await p.isVisible('.status.is-live'), 'live indicator on today');
  await p.screenshot({ path: '/tmp/sales-desktop.png', fullPage: true });
  // Live update: two more cash sales appear without reload.
  wp('option update cmb_dev_orders_extra 2');
  await p.waitForFunction(() => [...document.querySelectorAll('.tile')].some(t => t.textContent.includes('Sales') && t.querySelector('.tile-value').textContent === '9'), null, { timeout: 40000 }).then(() => ok(true, 'updates live (9 sales)')).catch(() => ok(false, 'live update'));
  // Change date.
  await p.click('button.nav >> nth=0');
  await p.waitForSelector('.status:not(.is-live)');
  ok(await p.isVisible('button.today'), 'past day shows Today button');
  ok(p.url().includes('date='), 'date in address: ' + p.url());
  await p.fill('input[type=date]', '2026-11-20'); await p.dispatchEvent('input[type=date]', 'change');
  await p.waitForFunction(() => document.querySelector('h2.day').textContent.includes('November 20'));
  ok(true, 'date picker changes day');
  await p.click('button.today');
  await p.waitForSelector('.status.is-live');
  ok(!p.url().includes('date='), 'Today goes back to live');
  ok(!(await p.$('select.loc')), 'no location pulldown');
  ok(await p.isVisible('.timeline .tl-chart'), 'timeline graph shows');
  ok(errs.length === 0, 'no page errors ' + errs.join(';'));
  // Phone.
  const ph = await login(b, 'admin', { width: 390, height: 844 });
  await ph.goto('http://localhost:8080/menu-board/sales/'); await ph.waitForSelector('.tile.grand');
  const overflow = await ph.evaluate(() => document.documentElement.scrollWidth > innerWidth);
  ok(!overflow, 'phone: no sideways scrolling');
  await ph.screenshot({ path: '/tmp/sales-phone.png', fullPage: true });
  // Volunteers: blocked until allowed.
  const st = await login(b, 'staff');
  let r = await st.goto('http://localhost:8080/menu-board/sales/');
  ok(r.status() === 403, 'Menu Editor blocked by default');
  let api = await st.evaluate(() => fetch('/wp-json/cmb/v1/sales').then(r => r.status));
  ok(api === 401 || api === 403, 'sales API blocked for Menu Editor (' + api + ')');
  wp('eval \'$s=get_option("cmb_settings"); $s["sales_for_editors"]=1; update_option("cmb_settings",$s);\'');
  r = await st.goto('http://localhost:8080/menu-board/sales/');
  await st.waitForSelector('.tile.grand');
  ok(r.status() === 200, 'Menu Editor allowed when setting is on');
  const v = await login(b, 'viewer');
  r = await v.goto('http://localhost:8080/menu-board/sales/');
  ok(r.status() === 403, 'subscriber blocked');
  const anon = await (await b.newContext()).newPage();
  api = await anon.goto('http://localhost:8080/wp-json/cmb/v1/sales');
  ok(api.status() === 401, 'not logged in: API 401');
  wp('eval \'$s=get_option("cmb_settings"); $s["sales_for_editors"]=0; update_option("cmb_settings",$s);\'');
  wp('option update cmb_dev_orders_extra 0');
  // Screens still work (catch-all rule not broken).
  const scr = await anon.goto('http://localhost:8080/menu-board/football-menu/');
  ok(scr.status() === 200, 'screen pages still load');
  console.log('Square order searches made:', wp('option get cmb_dev_orders_calls'));
  console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
  await b.close();
})();
