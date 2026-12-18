const { chromium } = require('/opt/node-tools/node_modules/playwright');
(async () => {
  const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  const p = await (await b.newContext({ viewport: { width: 1080, height: 1920 } })).newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto('http://localhost:8080/menu-board/football-photos/');
  await p.waitForSelector('.cmb-slide.is-active');
  await p.evaluate(() => { window.__fx = []; new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => n.classList && n.classList.contains('cmb-slide') && window.__fx.push(n.className)))).observe(document.querySelector('.cmb-stage'), { childList: true }); });
  let shot = 0;
  for (let t = 0; t < 40 && shot < 3; t++) {
    await p.waitForTimeout(500);
    const mid = await p.evaluate(() => { const s = document.querySelectorAll('.cmb-slide'); return s.length > 1 && /fx-(slide|wipe)/.test(s[s.length-1].className) ? s[s.length-1].className : null; });
    if (mid) { await p.waitForTimeout(350); await p.screenshot({ path: `/tmp/fx${shot++}.png`, scale: 'css' }); console.log('shot', mid); }
  }
  const fx = await p.evaluate(() => window.__fx);
  console.log(fx.join('\n'));
  let repeats = 0; const names = fx.map(c => (c.match(/fx-[\w-]+/) || ['fade'])[0]);
  for (let i = 1; i < names.length; i++) if (names[i] === names[i-1]) repeats++;
  console.log('slides', names.length, 'distinct', new Set(names).size, 'back-to-back repeats', repeats, 'errors', errs.length ? errs : 'none');
  await b.close();
})();
