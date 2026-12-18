const { chromium } = require('/opt/node-tools/node_modules/playwright');
(async () => {
  const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  const p = await (await b.newContext({ viewport: { width: 1080, height: 1920 } })).newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto('http://localhost:8080/menu-board/football-photos/');
  await p.waitForSelector('.cmb-slide-item.is-active img', { timeout: 60000 });
  await p.waitForTimeout(2500);
  const r = await p.evaluate(() => { const s = document.querySelector('.cmb-slide-item.is-active'); const f = s.querySelector('.cmb-frame').getBoundingClientRect(); const i = s.querySelector('img').getBoundingClientRect(); return { frame: [f.left, f.top, innerWidth - f.right, innerHeight - f.bottom], imgScaled: [Math.round(i.left), Math.round(i.top)] }; });
  console.log(JSON.stringify(r));
  console.log(r.frame.every(v => v === 50) ? 'PASS 50px margin on every side' : 'FAIL');
  await p.screenshot({ path: '/tmp/margin.png', scale: 'css' });
  console.log('errors', errs.length ? errs : 'none');
  await b.close();
})();
