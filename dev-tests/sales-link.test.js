const { chromium } = require('/opt/node-tools/node_modules/playwright');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
(async () => {
  const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  const a = await (await b.newContext({ viewport: { width: 1280, height: 1600 } })).newPage();
  a.on('dialog', d => d.accept());
  await a.goto('http://localhost:8080/wp-login.php');
  await a.fill('#user_login', 'admin'); await a.fill('#user_pass', 'admin'); await a.click('#wp-submit');
  await a.waitForLoadState('networkidle');
  const settings = 'http://localhost:8080/wp-admin/edit.php?post_type=cmb_item&page=cmb-settings';
  await a.goto(settings);
  await a.click('button[value=new]');
  await a.waitForSelector('#cmb_sales_secret');
  const link1 = await a.inputValue('#cmb_sales_secret');
  ok(/\/menu-board\/sales\/\?key=[A-Za-z0-9]{32}$/.test(link1), 'link made: ' + link1.replace(/key=.*/, 'key=…'));
  await a.locator('#cmb_sales_secret').screenshot({ path: '/tmp/x.png' }).catch(() => {});
  await a.locator('text=Link that works without logging in').locator('..').screenshot({ path: '/tmp/sales-link-settings.png' });
  // No login, any browser.
  const anonCtx = await b.newContext({ viewport: { width: 390, height: 844 } });
  const p = await anonCtx.newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  let r = await p.goto(link1);
  ok(r.status() === 200 && (r.headers()['x-robots-tag'] || '').includes('noindex'), 'opens without login, noindex header');
  await p.waitForSelector('.tile.grand');
  ok(await p.textContent('.tile.grand .tile-value') !== '', 'shows totals: ' + await p.textContent('.tile.grand .tile-value'));
  ok(!(await p.$('text=Log out')) && !(await p.$('text=Phone control')), 'no login links on the secret page');
  await p.click('button.nav >> nth=0'); await p.waitForSelector('button.today');
  ok(p.url().includes('key=') && p.url().includes('date='), 'date change keeps working');
  ok(errs.length === 0, 'no page errors');
  const api = await (await b.newContext()).newPage();
  r = await api.goto('http://localhost:8080/wp-json/cmb/v1/sales');
  ok(r.status() === 401, 'API without key refused');
  r = await api.goto('http://localhost:8080/menu-board/sales/?key=wrongwrongwrong');
  ok(r.status() === 403, 'wrong key refused');
  r = await api.goto('http://localhost:8080/menu-board/sales/');
  ok(r.url().includes('wp-login.php'), 'plain address still asks for login');
  // New link: old one stops.
  await a.goto(settings);
  await a.click('button[value=new]'); await a.waitForSelector('#cmb_sales_secret');
  const link2 = await a.inputValue('#cmb_sales_secret');
  ok(link2 !== link1, 'new link differs');
  r = await api.goto(link1); ok(r.status() === 403, 'old link stops working');
  r = await api.goto(link2); ok(r.status() === 200, 'new link works');
  // Turn off.
  await a.goto(settings);
  await a.click('button[value=off]'); await a.waitForSelector('text=Turn on the no-login link');
  r = await api.goto(link2); ok(r.status() === 403, 'link off: refused');
  // Not on the main site.
  const home = await (await api.goto('http://localhost:8080/')).text();
  ok(!home.includes('menu-board/sales'), 'not linked from the home page');
  console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
  await b.close();
})();
