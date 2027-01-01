// Pictures on a menu screen: conveyor belt and picture wall.
// Standalone: fakes the REST API in Playwright, no WordPress needed.
//   node dev-tests/menu-photos.test.js
const { chromium } = require('playwright');
const fs = require('fs');
const R = require('path').join(__dirname, '../assets/');

const pic = c => 'https://cdn.t/' + c + '.svg';
const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="600"><rect width="600" height="600" fill="teal"/></svg>';
const brand = { bg: '#10261a', panel: '#2a5335', text: '#fff', accent: '#fff', soldout: '#e5484d', logo: pic('logo'), footer_message: 'Sales benefit the Your School Instrumental Music Boosters • Thank you!', payment: { label: 'We accept', types: ['Cash', 'Credit & Debit', 'Apple Pay', 'Google Pay'] }, closed_image: '' };
const list = (from, n, word) => Array.from({ length: n }, (_, i) => ({
	id: from + i, name: word + ' ' + (i + 1), price_cents: 300, price_display: '$3', sold_out: false,
	image: pic(from + i), image_portrait: pic(from + i), image_tile: pic(from + i)
}));

let state;
function reset(photos) {
	state = { n: 1, blackout: false, photos, footer: photos === 'wall' ? 'payment' : 'message', sections: photos === 'wall'
		? [{ id: 3, name: 'Candy', items: list(300, 10, 'Candy') }]
		: [{ id: 1, name: 'Food', items: list(100, 11, 'Food item') }, { id: 2, name: 'Drinks', items: list(200, 8, 'Drink') }] };
}
const screen = () => ({
	version: '1000-' + state.n, asset_version: 'test', blackout: state.blackout,
	screen: { slug: 's', type: 'menu', headline: 'Concessions', menu_photos: state.photos, footer: state.footer, slide_seconds: 3, transition: 'fade' },
	brand, sections: JSON.parse(JSON.stringify(state.sections)), slides: []
});
const html = () => `<!doctype html><html><head><meta charset="utf-8"><style>${fs.readFileSync(R + 'display.css')}</style></head>
<body class="cmb-screen cmb-type-menu"><div id="cmb-root"></div><div id="cmb-status"></div>
<script>window.CMB_BOOT=${JSON.stringify({ slug: 's', screenApi: 'https://t/api/screen', versionApi: 'https://t/api/version', swUrl: '', swScope: '', pollMs: 200, initial: screen() })};</script>
<script>${fs.readFileSync(R + 'display.js')}</script></body></html>`;

let fails = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };

(async () => {
	const browser = await chromium.launch();
	const shapes = [['horizontal', 1920, 1080], ['vertical', 1080, 1920]];
	for (const photos of ['belt', 'wall']) for (const [shape, width, height] of shapes) {
		const t = photos + ' ' + shape + ': ';
		reset(photos);
		const ctx = await browser.newContext({ viewport: { width, height } });
		await ctx.route(/^https:/, route => {
			const u = new URL(route.request().url());
			if (u.hostname === 'cdn.t') {
				if (u.pathname === '/broken.svg') return route.abort();
				return route.fulfill({ contentType: 'image/svg+xml', body: svg });
			}
			if (u.pathname === '/api/version') return route.fulfill({ json: { version: '1000-' + state.n } });
			if (u.pathname === '/api/screen') return route.fulfill({ json: screen() });
			return route.fulfill({ contentType: 'text/html', body: html() });
		});
		const p = await ctx.newPage();
		const errors = [];
		p.on('pageerror', e => errors.push(e.message));
		await p.goto('https://t/');
		await p.waitForSelector('.cmb-tile-photo img');
		const live = async change => { change(); state.n++; await p.waitForTimeout(700); };
		const tiles = () => p.evaluate(() => {
			const set = new Set();
			document.querySelectorAll('.cmb-belt-tile img, .cmb-wall-tile img').forEach(i => set.add(i.src));
			return set.size;
		});
		const font = () => p.evaluate(() => getComputedStyle(document.querySelector('.cmb-item')).fontSize);
		const box = () => p.evaluate(() => {
			const r = s => { const e = document.querySelector(s); return e && e.getBoundingClientRect(); };
			const lists = r('.cmb-slots'), pics = r('.cmb-belt') || r('.cmb-wall'), foot = r('.cmb-menu').bottom;
			const apart = pics.top >= lists.bottom - 1 || pics.left >= lists.right - 1;
			const inside = [...document.querySelectorAll('.cmb-item')].every(i => i.getBoundingClientRect().bottom <= lists.bottom + 1);
			return apart && inside && pics.bottom <= innerHeight && foot <= innerHeight + 1;
		});
		const foot = () => p.evaluate(() => {
			const box = e => e.getBoundingClientRect(), f = document.querySelector('.cmb-foot'), r = box(f);
			const text = f.querySelector('.cmb-foot-message, .cmb-payments'), c = box(text), logos = [...f.querySelectorAll('img')];
			let fits = !document.querySelector('.cmb-header') && r.bottom > innerHeight - 30 && r.bottom <= innerHeight && text.scrollWidth <= text.clientWidth && c.height <= r.height + 1 && Math.abs(c.left + c.right - innerWidth) < 4;
			if (text.className === 'cmb-foot-message') fits = fits && logos.length === 2 && box(logos[0]).width > 50 && box(logos[0]).left < 30 && box(logos[1]).right > innerWidth - 30 && box(logos[0]).right < c.left && c.right < box(logos[1]).left && r.height > 90;
			else fits = fits && !logos.length && r.height < 60;
			return fits ? text.textContent.slice(0, 9) : 'bad layout';
		});
		const line = { message: 'Sales ben', payment: 'We accept' };
		await p.waitForTimeout(500); // The footer text is fitted again once the logos have loaded.
		ok(await foot() === line[state.footer], t + 'no header; footer fits, centered, message between two logos');
		await live(() => { state.footer = state.footer === 'message' ? 'payment' : 'message'; });
		ok(await foot() === line[state.footer], t + 'footers can be swapped');
		const total = state.sections.reduce((n, s) => n + s.items.length, 0);

		ok(await tiles() === total, t + 'every item has a picture');
		ok(await box(), t + 'pictures, lists and payment bar do not overlap');
		if (photos === 'belt') {
			const x = () => p.evaluate(() => new DOMMatrix(getComputedStyle(document.querySelector('.cmb-belt-track')).transform).m41);
			const a = await x(); await p.waitForTimeout(400);
			ok(await x() !== a, t + 'the belt moves');
			ok(await p.evaluate(() => document.querySelector('.cmb-belt').textContent === ''), t + 'only pictures, no names or prices');
			ok(await p.evaluate(() => {
				const tr = document.querySelector('.cmb-belt-track');
				const set = parseFloat(tr.style.getPropertyValue('--cmb-belt-set')) * Math.min(innerWidth, innerHeight) / 100;
				return tr.scrollWidth + set >= innerWidth;
			}), t + 'no gap when the belt starts over');
		} else {
			const look = () => p.evaluate(() => document.getElementById('cmb-root').innerHTML);
			const a = await look(); await p.waitForTimeout(3500);
			ok(await look() === a, t + 'the wall stands still');
		}

		const before = await font();
		await live(() => { state.sections[0].items[1].sold_out = true; });
		ok(await tiles() === total - 1 && await p.locator('.cmb-item.is-sold-out').count() === 1, t + 'sold out: picture goes, line stays marked');
		ok(await font() === before, t + 'sold out does not resize the list');
		await live(() => { state.sections[0].items[1].sold_out = false; state.sections[0].items[2].image_tile = null; });
		ok(await tiles() === total - 1, t + 'back in stock returns; an item with no photo is only listed');
		await live(() => { state.sections[0].items[3].image_tile = pic('broken'); });
		ok(await p.locator('.cmb-tile-nophoto').count() > 0, t + 'a photo that fails shows the name');

		await live(() => { state.blackout = true; });
		ok(await p.locator('.cmb-tile-photo').count() === 0, t + 'closed sign replaces everything');
		await live(() => { state.blackout = false; });
		ok(await tiles() > 0, t + 'menu and pictures come back');
		await live(() => { state.sections.forEach(s => s.items.forEach(i => { i.sold_out = true; })); });
		ok(await p.locator('.cmb-belt, .cmb-wall').count() === 0 && await p.locator('.cmb-item').count() === total, t + 'nothing to picture: plain menu');
		await live(() => { state.photos = ''; state.sections.forEach(s => s.items.forEach(i => { i.sold_out = false; })); });
		ok(await p.locator('.cmb-belt, .cmb-wall').count() === 0, t + 'switched off: plain menu');
		ok(errors.length === 0, t + 'no page errors ' + errors.join(' '));
		await ctx.close();
	}
	await browser.close();
	process.exit(fails ? 1 : 0);
})();
