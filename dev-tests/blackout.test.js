// Blackout button: the phone page turns every TV black and back on, live.
// Standalone: fakes the REST API in Playwright, no WordPress needed.
//   node dev-tests/blackout.test.js
const { chromium } = require('playwright');
const fs = require('fs');
const R = require('path').join(__dirname, '../assets/');

let state = { blackout: false, version: '1000-a' };
let n = 0;
const bump = () => { state.version = (1000 + ++n) + '-x'; };
const items = [
	{ id: 1, name: 'Hot Dog', price_cents: 300, category_id: 1, sold_out: false, hidden: false, order: 10, source: 'local' },
	{ id: 2, name: 'Nachos', price_cents: 400, category_id: 1, sold_out: false, hidden: false, order: 20, source: 'local' },
	{ id: 3, name: 'Water', price_cents: 200, category_id: 2, sold_out: false, hidden: false, order: 10, source: 'local' }
];
const brand = { bg: '#10261a', panel: '#2a5335', text: '#fff', accent: '#fff', soldout: '#e5484d', logo: '', payments: null };
const sections = [
	{ id: 1, name: 'Food', items: items.slice(0, 2).map(i => ({ ...i, price_display: '$' + i.price_cents / 100 })) },
	{ id: 2, name: 'Drinks', items: [{ ...items[2], price_display: '$2' }] }
];
const svgPhoto = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="900"><rect width="1600" height="900" fill="#c33"/></svg>');
function screen(type) {
	return {
		version: state.version, asset_version: 'test', blackout: state.blackout,
		screen: { type, headline: '', slide_seconds: 3, photo_zoom: true, photo_captions: true, transition: 'fade' },
		brand, sections: type === 'menu' ? sections : [], slides: type === 'media' ? [{ kind: 'image', url: svgPhoto }] : []
	};
}

const tvHtml = (slug, type) => `<!doctype html><html><head><meta charset="utf-8"><style>${fs.readFileSync(R + 'display.css')}</style></head>
<body class="cmb-screen cmb-type-${type}"><div id="cmb-root"></div><div id="cmb-status"></div>
<script>window.CMB_BOOT=${JSON.stringify({ slug, screenApi: 'http://t/api/screen/' + type, versionApi: 'http://t/api/version', swUrl: '', swScope: '', pollMs: 500, initial: screen(type) })};</script>
<script>${fs.readFileSync(R + 'display.js')}</script></body></html>`;
const phoneHtml = () => `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<style>${fs.readFileSync(R + 'manage.css')}${fs.readFileSync(R + 'nav.css')}</style></head><body><div id="app"></div>
<script>window.CMB_NAV=${JSON.stringify({ current: 'menu', user: 'Volunteer', links: [{ id: 'menu', label: 'Menu board', url: '#' }], logout: '#' })};</script>
<script>${fs.readFileSync(R + 'nav.js')}</script>
<script>window.CMB_MANAGE={api:'http://t/api/',mediaApi:'',nonce:'n'};</script>
<script>${fs.readFileSync(R + 'manage.js')}</script></body></html>`;

async function api(route) {
	const req = route.request();
	const path = new URL(req.url()).pathname.replace('/api/', '');
	let body;
	if (path === 'version') body = { version: state.version };
	else if (path.startsWith('screen/')) body = screen(path.split('/')[1]);
	else if (path === 'items') body = { version: state.version, blackout: state.blackout, categories: [{ id: 1, name: 'Food' }, { id: 2, name: 'Drinks' }], items };
	else if (path === 'blackout' && req.method() === 'POST') {
		const on = !!JSON.parse(req.postData()).on;
		if (on !== state.blackout) { state.blackout = on; bump(); }
		body = { blackout: state.blackout, version: state.version };
	} else return route.fulfill({ status: 404, body: '{}' });
	route.fulfill({ contentType: 'application/json', body: JSON.stringify(body) });
}

let fails = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const isBlack = p => p.evaluate(() => document.body.classList.contains('cmb-blackout') && !document.querySelector('#cmb-root').children.length && getComputedStyle(document.body).backgroundColor === 'rgb(0, 0, 0)');
const shot = process.env.SHOTS || '/tmp';

(async () => {
	const b = await chromium.launch();
	const errs = [];
	async function page(vp, html, dpr) {
		const p = await (await b.newContext({ viewport: vp, deviceScaleFactor: dpr || 1 })).newPage();
		p.on('pageerror', e => errs.push(e.message));
		await p.route('http://t/api/**', api);
		await p.route('http://t/page', r => r.fulfill({ contentType: 'text/html', body: html }));
		await p.goto('http://t/page');
		return p;
	}
	const menuTv = await page({ width: 1080, height: 1920 }, tvHtml('football-menu', 'menu'));
	const photoTv = await page({ width: 1080, height: 1920 }, tvHtml('football-photos', 'media'));
	const phone = await page({ width: 390, height: 844 }, phoneHtml(), 2);
	await phone.waitForSelector('[data-act=blackout]');
	await menuTv.waitForSelector('.cmb-menu');
	await photoTv.waitForSelector('.cmb-slide');

	ok((await phone.textContent('[data-act=blackout]')) === 'Turn screens black', 'phone shows "Turn screens black"');
	await phone.screenshot({ path: shot + '/blackout-phone-off.png' });

	// Cancel the confirm: nothing changes.
	phone.once('dialog', d => d.dismiss());
	await phone.click('[data-act=blackout]');
	await phone.waitForTimeout(300);
	ok(!state.blackout, 'cancel leaves screens on');

	phone.once('dialog', d => d.accept());
	await phone.click('[data-act=blackout]');
	await phone.waitForFunction(() => document.querySelector('[data-act=blackout]').textContent === 'Turn screens back on');
	ok(state.blackout, 'server is in blackout');
	ok(!!(await phone.$('.blackout-note')), 'phone shows the "TVs are black" note');
	await phone.screenshot({ path: shot + '/blackout-phone-on.png' });

	await menuTv.waitForFunction(() => document.body.classList.contains('cmb-blackout'), null, { timeout: 3000 });
	await photoTv.waitForFunction(() => document.body.classList.contains('cmb-blackout'), null, { timeout: 3000 });
	ok(await isBlack(menuTv), 'menu TV is black');
	ok(await isBlack(photoTv), 'photo TV is black');
	await photoTv.waitForTimeout(3500); // a slide change would have happened here
	ok(await isBlack(photoTv), 'photo TV stays black (slideshow stopped)');

	// A TV restarting during blackout starts black.
	await menuTv.reload();
	await menuTv.waitForTimeout(300);
	ok(await isBlack(menuTv), 'menu TV starts black after a reload');

	await phone.click('[data-act=blackout]'); // no confirm needed to turn back on
	await phone.waitForFunction(() => document.querySelector('[data-act=blackout]').textContent === 'Turn screens black');
	ok(!state.blackout, 'server is out of blackout');
	await menuTv.waitForSelector('.cmb-menu', { timeout: 3000 });
	await photoTv.waitForSelector('.cmb-slide', { timeout: 3000 });
	ok(!(await menuTv.evaluate(() => document.body.classList.contains('cmb-blackout'))), 'menu TV is back');
	ok(await menuTv.$$eval('.cmb-item, li', x => x.length) > 0, 'menu TV shows items again');
	ok(!(await phone.$('.blackout-note')), 'phone note gone');

	ok(!errs.length, 'no page errors ' + errs.join(' | '));
	console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
	await b.close();
	process.exit(fails ? 1 : 0);
})();
