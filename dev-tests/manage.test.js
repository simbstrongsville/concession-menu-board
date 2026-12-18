const { chromium, devices } = require('/opt/node-tools/node_modules/playwright');
const BASE = 'http://localhost:8080';
const out = '/home/claude/cmb/dev/shots/';
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
async function login(browser, user, pass) {
  const ctx = await browser.newContext({ ...devices['iPhone 13'], defaultBrowserType: undefined });
  const page = await ctx.newPage();
  page.on('pageerror', e => errors.push(user + ': ' + e.message));
  page.on('dialog', d => d.accept());
  await page.goto(BASE + '/menu-board/');
  await page.fill('#user_login', user); await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  return { ctx, page };
}
const errors = [];
(async () => {
  const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
  // Anonymous -> login page.
  const anon = await browser.newPage(); await anon.goto(BASE + '/menu-board/');
  ok(anon.url().includes('wp-login.php'), 'logged-out visitor is sent to login');
  await anon.close();

  const a = await login(browser, 'staff', 'staff');
  await a.page.waitForSelector('.row');
  ok(a.page.url().replace(/\/$/, '').endsWith('/menu-board'), 'Menu Editor lands on the phone page after login');
  await a.page.screenshot({ path: out + 'phone-list.png' });
  const b = await login(browser, 'admin', 'admin');
  await b.page.waitForSelector('.row');

  const row = a.page.locator('.row', { hasText: 'Pretzel' });
  await row.locator('.toggle').click();
  await a.page.waitForSelector('.row.out >> text=Pretzel');
  ok(true, 'tap marks Pretzel sold out');
  const menu = await (await fetch(BASE + '/wp-json/cmb/v1/menu')).json();
  ok(menu.sections.some(s => s.items.some(i => i.name === 'Pretzel' && i.sold_out)), 'screen feed shows Pretzel sold out');
  await b.page.waitForSelector('.row.out >> text=Pretzel', { timeout: 12000 }).then(() => ok(true, 'second phone sees the change by itself'), () => ok(false, 'second phone sees the change by itself'));
  await a.page.screenshot({ path: out + 'phone-soldout.png' });

  // Edit price.
  await a.page.locator('.row', { hasText: 'Pretzel' }).locator('.info').click();
  await a.page.fill('input[name=price]', '3.50');
  await a.page.screenshot({ path: out + 'phone-edit.png' });
  await a.page.click('.sheet [type=submit]');
  await a.page.waitForSelector('.row >> text=$3.50');
  ok(true, 'price edited to $3.50');
  await a.page.locator('.row', { hasText: 'Pretzel' }).locator('.info').click();
  ok(await a.page.locator('text=Use Square price: $3').count() === 1, 'offers to go back to the Square price');
  await a.page.click('text=Use Square price: $3');
  await a.page.waitForSelector('.row:has-text("Pretzel") >> text=$3');

  // Add + delete local item.
  await a.page.click('[data-act=add]');
  await a.page.fill('input[name=name]', 'Walking Taco'); await a.page.fill('input[name=price]', '5');
  await a.page.click('.sheet [type=submit]');
  await a.page.waitForSelector('.row >> text=Walking Taco');
  ok(true, 'added Walking Taco');
  await a.page.locator('.row', { hasText: 'Walking Taco' }).locator('.info').click();
  await a.page.click('[data-act=remove]');
  await a.page.waitForFunction(() => !document.body.innerText.includes('Walking Taco'));
  ok(true, 'deleted Walking Taco');

  // On/off switch.
  const feedHas = async n => (await (await fetch(BASE + '/wp-json/cmb/v1/menu')).json()).sections.some(s => s.items.some(i => i.name === n));
  const hotdog = a.page.locator('.row', { hasText: 'Hotdog' });
  await hotdog.locator('.switch').click();
  await a.page.waitForSelector('.row.off >> text=Hotdog');
  ok(!(await feedHas('Hotdog')), 'switch takes Hotdog off the screens');
  await a.page.locator('.row', { hasText: 'Hotdog' }).locator('.switch').click();
  await a.page.waitForSelector('.row.in >> text=Hotdog');
  ok(await feedHas('Hotdog'), 'switch puts Hotdog back on the screens');
  const gat = a.page.locator('.row', { hasText: 'Gatorade' });
  const wasOn = await gat.locator('.switch.is-on').count();
  await gat.locator('.switch').click();
  await a.page.waitForTimeout(800);
  ok((await feedHas('Gatorade')) === !wasOn, 'hidden item Gatorade can be switched on');
  await gat.locator('.switch').click(); await a.page.waitForTimeout(800);
  await a.page.screenshot({ path: out + 'phone-switches.png' });

  // Clear all sold out.
  await a.page.click('[data-act=reset]');
  await a.page.waitForFunction(() => !document.querySelector('.row.out'));
  ok(true, 'clear all sold out');

  // Menu sheet: staff has no sync, admin does.
  await a.page.click('[data-act=menu]');
  ok(await a.page.locator('[data-act=sync]').count() === 0, 'Menu Editor has no Square sync button');
  ok(await a.page.locator('.screens li').count() >= 2, 'screens listed in menu');
  await b.page.click('[data-act=menu]');
  await b.page.click('[data-act=sync]');
  await b.page.waitForSelector('#toast.show');
  ok((await b.page.textContent('#toast')).includes('Sync finished'), 'admin can sync from the phone');

  // Subscriber blocked.
  const v = await login(browser, 'viewer', 'viewer');
  await v.page.goto(BASE + '/menu-board/');
  ok((await v.page.textContent('body')).includes('not allowed'), 'other accounts are blocked');

  console.log('errors:', errors.length ? errors : 'none');
  console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
  await browser.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
