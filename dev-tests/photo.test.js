const { chromium } = require('/opt/node-tools/node_modules/playwright');
const BASE = 'http://localhost:8080';
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const slide = async () => (await (await fetch(BASE + '/wp-json/cmb/v1/screen/football-photos')).json()).slides.find(s => s.name === 'Pretzel');
async function shownOn(b, w, h) {
  const p = await (await b.newContext({ viewport: { width: w, height: h } })).newPage();
  await p.goto(BASE + '/menu-board/football-photos/');
  await p.waitForFunction(() => { const c = document.querySelector('.cmb-slide.is-active .cmb-caption-name'); return c && c.textContent === 'Pretzel'; }, null, { timeout: 90000 });
  const src = await p.evaluate(() => document.querySelector('.cmb-slide.is-active img').src);
  await p.close(); return src;
}
(async () => {
  const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })).newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto(BASE + '/menu-board/'); await p.fill('#user_login', 'staff'); await p.fill('#user_pass', 'staff'); await p.click('#wp-submit');
  await p.waitForSelector('.row');
  await p.locator('.row', { hasText: 'Pretzel' }).locator('.info').click();
  await p.setInputFiles('input[data-kind=landscape]', '/tmp/pretzel-4k.jpg');
  await p.waitForSelector('.sheet img.landscape[src*="pretzel-4k"]', { timeout: 30000 });
  await p.setInputFiles('input[data-kind=portrait]', '/tmp/pretzel-portrait.jpg');
  await p.waitForSelector('.sheet img.portrait', { timeout: 30000 });
  ok(true, 'phone uploads a landscape and a portrait photo');
  await p.waitForTimeout(500);
  await p.screenshot({ path: '/home/claude/cmb/dev/shots/phone-photo.png', fullPage: true });
  const s = await slide();
  ok(s.url.includes('pretzel-4k') && !s.url.includes('-scaled'), 'landscape TVs get the full-size landscape photo');
  ok(s.url_portrait.includes('pretzel-portrait') && !s.url_portrait.includes('-scaled'), 'portrait TVs get the full-size portrait photo');
  ok((await shownOn(b, 3840, 2160)).includes('pretzel-4k'), 'horizontal TV shows the landscape photo');
  ok((await shownOn(b, 2160, 3840)).includes('pretzel-portrait'), 'vertical TV shows the portrait photo');
  await p.click('[data-act=photo-remove][data-kind=landscape]');
  await p.waitForFunction(() => document.querySelector('#toast').textContent.includes('Photo removed'));
  const s2 = await slide();
  ok(s2.url.includes('pretzel-portrait'), 'with only a portrait photo, horizontal TVs fall back to it');
  console.log('errors', errs.length ? errs : 'none'); console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
  await b.close();
})();
