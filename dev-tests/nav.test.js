/* The four phone pages (menu board, sales tally, volunteer check-in, inventory):
 * login needed, who sees what, and the ☰ menu at the top left.
 * Needs a throwaway local WordPress with all three plugins active, set up as in
 * volunteer-signup/dev-tests/README.md, concession-inventory's square-mock.php
 * as a must-use plugin, and users lead/lead (Concessions Lead), ed/ed (Menu
 * Editor), helper/helper (Volunteer Check-in Helper) and admin/admin.
 * node dev-tests/nav.test.js http://localhost:8090 */
const { chromium } = require('playwright');
const base = process.argv[2] || 'http://localhost:8090', shots = process.env.SHOTS || '/tmp/nav-shots';
require('fs').mkdirSync(shots, { recursive: true });
let fails = 0;
const ok = (l, c, x) => { if (!c) fails++; console.log((c ? 'PASS ' : 'FAIL ') + l + (c ? '' : ' ' + JSON.stringify(x))); };
const pages = { menu: '/menu-board/', sales: '/menu-board/sales/', checkin: '/?vsu=checkin', inventory: '/concession-inventory/' };
const BTN = '[data-cmb-nav]';

(async () => {
	const b = await chromium.launch();
	const errs = [];
	const open = async (w, storageState) => {
		const ctx = await b.newContext({ viewport: { width: w || 390, height: 844 }, deviceScaleFactor: 2, storageState });
		const p = await ctx.newPage(); p.setDefaultTimeout(8000);
		p.on('pageerror', (e) => errs.push(e.message));
		return p;
	};
	const login = async (p, u) => { await p.fill('#user_login', u); await p.fill('#user_pass', u); await p.click('#wp-submit'); };
	const labels = (p) => p.locator('.cmb-nav-item').evaluateAll((a) => a.map((x) => x.textContent.replace('✓', '')));

	// Signed out.
	let p = await open();
	for (const [n, u] of Object.entries(pages)) {
		await p.goto(base + u);
		ok(n + ' asks for a login', p.url().includes('wp-login'), p.url());
	}
	await p.goto(base + '/menu-board/sales/?key=abcdefghijklmnopqrstuvwxyz123456');
	ok('old no-login sales link asks for a login', p.url().includes('wp-login'), p.url());
	for (const r of ['/wp-json/cmb/v1/sales', '/wp-json/cmb/v1/items', '/wp-json/cinv/v1/state']) ok(r + ' closed', (await p.request.get(base + r)).status() === 401);
	ok('TVs still get their updates', (await p.request.get(base + '/wp-json/cmb/v1/version')).status() === 200);

	// Concessions Lead, phone and desktop.
	await p.goto(base + '/wp-login.php'); await login(p, 'lead');
	await p.waitForSelector(BTN);
	ok('lead lands on the menu board', p.url() === base + pages.menu, p.url());
	const all = ['Menu board', 'Sales tally', 'Volunteer check-in', 'Inventory', 'Log out'];
	const state = await p.context().storageState();
	await Promise.all([390, 1200].map(async (w) => {
		const p = await open(w, state);
		for (const [n, u] of Object.entries(pages)) {
			await p.goto(base + u); await p.waitForSelector(BTN);
			await p.waitForTimeout(400);
			ok(n + ' ' + w + ': one button', await p.locator(BTN).count() === 1);
			const box = await p.locator(BTN).boundingBox();
			const wrap = w > 860 && n === 'inventory' ? 170 : 0; // That page is a centred column.
			ok(n + ' ' + w + ': button on the left', box.x - wrap < 20 && box.width === 44, box);
			await p.screenshot({ path: `${shots}/${n}-${w}.png` });
			await p.click(BTN); await p.waitForTimeout(200);
			const m = await p.locator('.cmb-nav-menu').boundingBox();
			ok(n + ' ' + w + ': menu opens under it', Math.abs(m.x - Math.max(8, box.x)) < 2 && m.y >= box.y + box.height && m.x + m.width <= w, m);
			ok(n + ' ' + w + ': all links', JSON.stringify(await labels(p)) === JSON.stringify(all), await labels(p));
			ok(n + ' ' + w + ': this page is ticked', await p.locator('.cmb-nav-item.is-here').count() === 1);
			await p.screenshot({ path: `${shots}/${n}-${w}-open.png` });
			await p.keyboard.press('Escape');
			ok(n + ' ' + w + ': Escape closes', await p.locator('.cmb-nav-menu').count() === 0);
			ok(n + ' ' + w + ': no sideways scroll', await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
		}
	}));
	await p.goto(base + pages.inventory); await p.waitForSelector('.tabs');
	ok('lead gets no wp-admin links on inventory', await p.locator('a[href*="wp-admin"]').count() === 0);
	for (const u of ['admin.php?page=cinv-settings', 'admin.php?page=cinv-items', 'edit.php?post_type=cmb_item&page=cmb-settings', 'users.php', 'edit.php', 'plugins.php']) {
		const r = await p.goto(base + '/wp-admin/' + u);
		ok('lead cannot open ' + u, r.status() === 403, r.status());
	}
	// Walk the menu, then log out from inventory and come back to it.
	await p.goto(base + pages.menu);
	for (const [l, n] of [['Sales tally', 'sales'], ['Volunteer check-in', 'checkin'], ['Inventory', 'inventory']]) {
		await p.click(BTN); await p.click('.cmb-nav-item >> text=' + l); await p.waitForSelector(BTN);
		ok('menu goes to ' + l, p.url().startsWith(base + pages[n]), p.url());
	}
	await p.click(BTN); await p.click('text=Log out'); await p.waitForSelector('#user_login');
	await login(p, 'lead'); await p.waitForSelector('.tabs');
	ok('after logging out and in, back on inventory', p.url().startsWith(base + pages.inventory), p.url());

	// Signed out while the sales tally is open.
	await p.goto(base + pages.sales); await p.waitForSelector(BTN);
	await p.context().clearCookies();
	await p.click('[aria-label="Previous day"]'); await p.waitForURL(/wp-login/).catch(() => {});
	ok('sales tally goes to the login when signed out', p.url().includes('wp-login'), p.url());

	// The others keep what they had.
	await Promise.all([['ed', ['Menu board', 'Volunteer check-in', 'Log out'], 403], ['helper', ['Volunteer check-in', 'Log out'], 403], ['admin', all, 200]].map(async ([u, want, inv]) => {
		const p = await open();
		await p.goto(base + pages.checkin); await login(p, u); await p.click(BTN);
		ok(u + ' menu', JSON.stringify(await labels(p)) === JSON.stringify(want), await labels(p));
		ok(u + ' inventory ' + inv, (await p.goto(base + pages.inventory)).status() === inv);
		if (u === 'admin') { await p.waitForSelector(BTN); ok('admin keeps Settings link', await p.locator('.top a >> text=Settings').count() === 1); }
	}));
	ok('no script errors', !errs.length, errs);
	console.log(fails ? fails + ' FAILED' : 'ALL PASS');
	await b.close();
	process.exit(fails ? 1 : 0);
})();
