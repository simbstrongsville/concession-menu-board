const { chromium } = require('/opt/node-tools/node_modules/playwright');
const AUTH = 'Basic ' + Buffer.from('staff:APP_PASSWORD').toString('base64');
const BASE = 'http://localhost:8080';
const out = '/home/claude/cmb/dev/shots/';
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
async function api(method, path, body) {
  const r = await fetch(BASE + '/wp-json/cmb/v1' + path, { method, headers: { Authorization: AUTH, 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
  return r.json();
}
(async () => {
  const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--autoplay-policy=no-user-gesture-required'] });
  const errors = [];
  for (const [label, w, h] of [['landscape', 3840, 2160], ['portrait', 2160, 3840]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    page.on('console', m => { if (m.type() === 'error') errors.push(label + ': ' + m.text()); });
    page.on('pageerror', e => errors.push(label + ': ' + e.message));
    await page.goto(BASE + '/menu-board/football-menu/');
    await page.waitForSelector('.cmb-item'); await page.waitForTimeout(800);
    const m = await page.evaluate(() => ({ font: getComputedStyle(document.documentElement).fontSize, slots: document.querySelector('.cmb-slots').children.length, items: document.querySelectorAll('.cmb-item').length, overflow: document.documentElement.scrollHeight > innerHeight || [...document.querySelectorAll('.cmb-section')].some(s => s.getBoundingClientRect().right > innerWidth + 1 || s.getBoundingClientRect().bottom > innerHeight + 1) }));
    console.log(label, JSON.stringify(m));
    ok(!m.overflow && m.items > 25, label + ': all items fit on screen');
    ok(parseFloat(m.font) > 40, label + ': text is large (' + m.font + ')');
    await page.screenshot({ path: out + 'menu-' + label + '.png' });
    await ctx.close();
  }

  // Live update + offline.
  const ctx = await browser.newContext({ viewport: { width: 3840, height: 2160 } });
  const page = await ctx.newPage();
  page.on('pageerror', e => errors.push('live: ' + e.message));
  await page.goto(BASE + '/menu-board/football-menu/');
  await page.waitForSelector('.cmb-item');
  await page.evaluate(() => navigator.serviceWorker.ready);
  await page.reload(); await page.waitForSelector('.cmb-item'); // now controlled by SW, page cached
  const items = (await api('GET', '/items')).items;
  const target = items.find(i => i.name === 'Fresh Popcorn');
  await api('PATCH', '/items/' + target.id, { sold_out: true, price_cents: 250 });
  await page.waitForFunction(() => [...document.querySelectorAll('.cmb-item.is-sold-out .cmb-item-name')].some(n => n.textContent === 'Fresh Popcorn'), null, { timeout: 15000 }).then(() => ok(true, 'sold out shows without reload'), () => ok(false, 'sold out shows without reload'));
  await page.screenshot({ path: out + 'menu-soldout.png' });
  const navs = await page.evaluate(() => performance.getEntriesByType('navigation').length);
  ok(navs === 1, 'no page reload happened');

  await ctx.setOffline(true);
  await page.waitForTimeout(6000);
  ok(await page.locator('.cmb-item').count() > 25, 'still showing menu while offline');
  await page.reload();
  await page.waitForSelector('.cmb-item', { timeout: 10000 }).then(() => ok(true, 'reload while offline still shows menu (service worker)'), () => ok(false, 'reload while offline still shows menu (service worker)'));
  ok(await page.evaluate(() => [...document.querySelectorAll('.cmb-item.is-sold-out .cmb-item-name')].some(n => n.textContent === 'Fresh Popcorn')), 'offline copy has latest sold-out state');
  await page.waitForTimeout(17000);
  ok(await page.evaluate(() => document.getElementById('cmb-status').className === 'is-offline'), 'offline marker appears');
  await ctx.setOffline(false);
  await api('PATCH', '/items/' + target.id, { sold_out: false, reset_price: true });
  await page.waitForFunction(() => document.getElementById('cmb-status').className === '' && ![...document.querySelectorAll('.cmb-item.is-sold-out .cmb-item-name')].some(n => n.textContent === 'Fresh Popcorn'), null, { timeout: 20000 }).then(() => ok(true, 'catches up when back online'), () => ok(false, 'catches up when back online'));
  await ctx.close();

  // Media screen.
  const mctx = await browser.newContext({ viewport: { width: 2160, height: 3840 } });
  const mp = await mctx.newPage();
  mp.on('pageerror', e => errors.push('media: ' + e.message));
  await mp.goto(BASE + '/menu-board/football-photos/');
  await mp.waitForSelector('.cmb-slide.is-active img'); await mp.waitForTimeout(1200);
  await mp.screenshot({ path: out + 'media-1-promo.png' });
  await mp.waitForSelector('.cmb-slide.is-active video', { timeout: 8000 }).then(() => ok(true, 'video slide plays'), () => ok(false, 'video slide plays'));
  await mp.waitForTimeout(1500);
  ok(await mp.evaluate(() => { const v = document.querySelector('.cmb-slide.is-active video'); return v && !v.paused && v.currentTime > 0; }), 'video autoplays');
  await mp.waitForSelector('.cmb-slide.is-active.cmb-slide-item', { timeout: 10000 }).then(() => ok(true, 'item photo slide after video'), () => ok(false, 'item photo slide after video'));
  await mp.waitForTimeout(1200);
  await mp.screenshot({ path: out + 'media-2-item.png' });
  await mctx.close();

  console.log('console errors:', errors.length ? errors : 'none');
  console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
  await browser.close();
})();
