const { chromium } = require('/opt/node-tools/node_modules/playwright');
(async () => {
  const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  for (const [w, h, n] of [[1080, 1920, 'portrait'], [1920, 1080, 'landscape']]) {
    const p = await (await b.newContext({ viewport: { width: w, height: h } })).newPage();
    const errs = []; p.on('pageerror', e => errs.push(e.message));
    await p.goto('http://localhost:8080/menu-board/football-photos/');
    await p.waitForSelector('.cmb-slide-item.is-active img', { timeout: 60000 });
    await p.waitForTimeout(2800);
    const r = await p.evaluate(() => { const s = document.querySelector('.cmb-slide-item.is-active'); const img = s.querySelector('img'); const box = s.querySelector('.cmb-photo').getBoundingClientRect(); const cap = s.querySelector('.cmb-caption'); const ir = img.getBoundingClientRect();
      // visible photo rect under object-fit: contain
      const sc = Math.min(ir.width / img.naturalWidth, ir.height / img.naturalHeight); const pw = img.naturalWidth * sc, ph = img.naturalHeight * sc; const l = ir.left + (ir.width - pw) / 2, t = ir.top + (ir.height - ph) / 2;
      return { inside: l >= box.left - 0.5 && t >= box.top - 0.5 && l + pw <= box.right + 0.5 && t + ph <= box.bottom + 0.5, capTop: cap ? Math.round(cap.getBoundingClientRect().top) : null, boxBottom: Math.round(box.bottom) }; });
    console.log(n, JSON.stringify(r), r.inside && (r.capTop === null || r.capTop >= r.boxBottom) ? 'PASS whole photo visible, not under name box' : 'FAIL', 'errors', errs.length ? errs : 'none');
    await p.screenshot({ path: `/tmp/fit-${n}.png`, scale: 'css' });
    await p.close();
  }
  await b.close();
})();
