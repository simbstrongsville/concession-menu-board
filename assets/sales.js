/* Concession Menu Board: live sales tally page. Reads /wp-json/cmb/v1/sales. */
(function () {
	'use strict';
	var B = window.CMB_SALES;
	var app = document.getElementById('app');
	var params = new URLSearchParams(location.search);
	var state = {
		date: params.get('date') || '',          // '' = today
		product: localStorage.getItem('cmb-sales-product') || '*', // timeline: '*' = all products
		data: null,
		error: '',
		loading: false
	};
	var timer = null;

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (text != null) e.textContent = text;
		return e;
	}
	function money(cents) {
		var neg = cents < 0;
		var s = (Math.abs(cents) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		return (neg ? '−$' : '$') + s;
	}
	function num(n) { return Number(n).toLocaleString('en-US'); }
	function shiftDate(ymd, days) {
		var p = ymd.split('-').map(Number);
		var d = new Date(Date.UTC(p[0], p[1] - 1, p[2] + days));
		return d.toISOString().slice(0, 10);
	}
	function prettyDate(ymd) {
		var p = ymd.split('-').map(Number);
		return new Date(p[0], p[1] - 1, p[2]).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
	}
	function timeIn(iso, tz) {
		try { return new Date(iso).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', timeZone: tz }); }
		catch (e) { return new Date(iso).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }); }
	}

	function load() {
		clearTimeout(timer);
		state.loading = true;
		var url = B.api + (B.api.indexOf('?') < 0 ? '?' : '&') + 'date=' + encodeURIComponent(state.date) + (B.key ? '&key=' + encodeURIComponent(B.key) : '') + '&_=' + Date.now();
		fetch(url, { headers: B.nonce ? { 'X-WP-Nonce': B.nonce } : {}, credentials: B.key ? 'omit' : 'same-origin', cache: 'no-store' })
			.then(function (r) {
				return r.json().then(function (j) {
					if (!r.ok) throw new Error(j && j.message ? j.message : 'HTTP ' + r.status);
					return j;
				});
			})
			.then(function (j) {
				state.data = j;
				state.error = '';
			})
			.catch(function (e) {
				state.error = e.message === 'Failed to fetch' ? 'No connection. Showing the last numbers.' : e.message;
			})
			.then(function () {
				state.loading = false;
				render();
				schedule();
			});
	}

	function schedule() {
		clearTimeout(timer);
		var live = !state.data || state.data.is_today;
		if (!live || document.hidden) return;
		var secs = (state.data && state.data.refresh_seconds) || 15;
		timer = setTimeout(load, secs * 1000);
	}

	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) load(); else clearTimeout(timer);
	});

	function setDate(d) {
		var today = state.data ? state.data.today : '';
		state.date = d && d !== today ? d : '';
		var q = new URLSearchParams(location.search);
		if (state.date) q.set('date', state.date); else q.delete('date');
		history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
		load();
	}

	function tile(label, value, cls) {
		var t = el('div', 'tile' + (cls ? ' ' + cls : ''));
		t.appendChild(el('div', 'tile-label', label));
		t.appendChild(el('div', 'tile-value', value));
		return t;
	}

	// A live refresh rebuilds the page; wait while the product picker is open.
	var renderLater = false;
	function render() {
		var a = document.activeElement;
		if (a && a.classList && a.classList.contains('tl-pick') && app.contains(a)) {
			renderLater = true;
			return;
		}
		renderLater = false;
		var d = state.data;
		app.innerHTML = '';
		if (!d) {
			app.appendChild(el('p', state.error ? 'error' : 'loading', state.error || 'Loading…'));
			return;
		}

		// Header.
		var head = el('header', 'head');
		var brand = el('div', 'brand');
		if (B.logo) { var lg = el('img', 'logo'); lg.src = B.logo; lg.alt = ''; brand.appendChild(lg); }
		var titles = el('div');
		titles.appendChild(el('h1', '', 'Sales tally'));
		var status = el('div', 'status' + (d.is_today ? ' is-live' : ''));
		if (d.is_today) {
			status.appendChild(el('span', 'dot'));
			status.appendChild(document.createTextNode('Live · updated ' + timeIn(d.fetched_at, d.timezone)));
		} else {
			status.textContent = 'Past day';
		}
		titles.appendChild(status);
		brand.appendChild(titles);
		head.appendChild(brand);

		var controls = el('div', 'controls');
		var dateBox = el('div', 'date');
		var prev = el('button', 'nav', '‹'); prev.type = 'button'; prev.title = 'Previous day'; prev.setAttribute('aria-label', 'Previous day');
		prev.onclick = function () { setDate(shiftDate(d.date, -1)); };
		var input = el('input'); input.type = 'date'; input.value = d.date; input.max = d.today; input.setAttribute('aria-label', 'Report date');
		input.onchange = function () { if (input.value) setDate(input.value); };
		var next = el('button', 'nav', '›'); next.type = 'button'; next.title = 'Next day'; next.setAttribute('aria-label', 'Next day');
		next.disabled = d.is_today;
		next.onclick = function () { setDate(shiftDate(d.date, 1)); };
		dateBox.appendChild(prev); dateBox.appendChild(input); dateBox.appendChild(next);
		controls.appendChild(dateBox);
		if (!d.is_today) {
			var todayBtn = el('button', 'today', 'Today'); todayBtn.type = 'button';
			todayBtn.onclick = function () { setDate(''); };
			controls.appendChild(todayBtn);
		}
		head.appendChild(controls);
		app.appendChild(head);

		if (state.error) app.appendChild(el('p', 'error', state.error));

		var main = el('main', 'grid');

		// Money and counts.
		var totals = el('section', 'totals');
		totals.appendChild(el('h2', 'day', prettyDate(d.date)));
		var tiles = el('div', 'tiles');
		tiles.appendChild(tile('Sales', num(d.orders)));
		tiles.appendChild(tile('Items sold', num(d.items_sold)));
		tiles.appendChild(tile('Cash', money(d.cash)));
		tiles.appendChild(tile('Credit card', money(d.card)));
		if (d.other) tiles.appendChild(tile('Other', money(d.other)));
		tiles.appendChild(tile('Tips', money(d.tips)));
		if (d.refunds) tiles.appendChild(tile('Refunds', money(-d.refunds), 'neg'));
		tiles.appendChild(tile('Grand total', money(d.total), 'grand'));
		totals.appendChild(tiles);
		if (d.last_sale) totals.appendChild(el('p', 'note', 'Last sale at ' + timeIn(d.last_sale, d.timezone) + (d.orders ? ' · average sale ' + money(Math.round((d.cash + d.card + d.other) / d.orders)) : '')));
		main.appendChild(totals);

		// Products.
		var prod = el('section', 'products');
		var ph = el('h2', '', 'Sold by product');
		prod.appendChild(ph);
		if (!d.items.length) {
			prod.appendChild(el('p', 'empty', d.is_today ? 'No sales yet today.' : 'No sales on this day.'));
		} else {
			var max = d.items[0].qty || 1;
			var list = el('ol', 'items');
			d.items.forEach(function (it) {
				var li = el('li');
				var bar = el('span', 'bar'); bar.style.width = Math.max(2, Math.round(it.qty / max * 100)) + '%';
				li.appendChild(bar);
				li.appendChild(el('span', 'name', it.name));
				li.appendChild(el('span', 'qty', num(it.qty)));
				li.appendChild(el('span', 'amt', money(it.cents)));
				list.appendChild(li);
			});
			prod.appendChild(list);
		}
		main.appendChild(prod);
		main.appendChild(timeline(d));
		app.appendChild(main);

		var foot = el('footer', 'foot');
		if (B.back) { var a = el('a', '', '← Phone control'); a.href = B.back; foot.appendChild(a); }
		if (B.logout) { var lo = el('a', '', 'Log out'); lo.href = B.logout; foot.appendChild(lo); }
		foot.appendChild(el('span', 'src', 'From Square, card amounts before tips'));
		app.appendChild(foot);
	}

	// ---- Timeline: how many of one product sold in each 5-minute slot. ----
	var SVGNS = 'http://www.w3.org/2000/svg';
	function svg(tag, attrs) {
		var e = document.createElementNS(SVGNS, tag);
		for (var k in attrs) e.setAttribute(k, attrs[k]);
		return e;
	}
	function clock(mins, withMinutes) {
		mins = ((mins % 1440) + 1440) % 1440;
		var h = Math.floor(mins / 60), m = mins % 60, ap = h < 12 ? 'AM' : 'PM';
		var h12 = h % 12 || 12;
		return h12 + (withMinutes || m ? ':' + (m < 10 ? '0' : '') + m : '') + ' ' + ap;
	}
	function niceStep(max) {
		var steps = [1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000];
		for (var i = 0; i < steps.length; i++) if (max / steps[i] <= 4) return steps[i];
		return Math.ceil(max / 4);
	}
	function productKey(it) { return it.name; }

	function timeline(d) {
		var sec = el('section', 'timeline');
		var head = el('div', 'tl-head');
		head.appendChild(el('h2', '', 'Sales through the day'));
		var bm = d.bucket_minutes || 5;

		var items = d.items || [];
		var pick = el('select', 'tl-pick'); pick.setAttribute('aria-label', 'Product for the timeline');
		var all = el('option', '', 'All products'); all.value = '*'; pick.appendChild(all);
		items.slice().sort(function (a, b) { return a.name.localeCompare(b.name); }).forEach(function (it) {
			var o = el('option', '', it.name); o.value = productKey(it); pick.appendChild(o);
		});
		var chosen = state.product === '*' ? null : items.filter(function (it) { return productKey(it) === state.product; })[0];
		pick.value = chosen ? state.product : '*';
		pick.onchange = function () {
			state.product = pick.value;
			localStorage.setItem('cmb-sales-product', pick.value);
			pick.blur();
			render();
		};
		pick.onblur = function () { if (renderLater) setTimeout(render, 0); };
		if (items.length) head.appendChild(pick);
		sec.appendChild(head);

		// Slot -> quantity for the chosen product (or every product).
		var slots = {};
		(chosen ? [chosen] : items).forEach(function (it) {
			(it.times || []).forEach(function (p) { slots[p[0]] = (slots[p[0]] || 0) + p[1]; });
		});
		var keys = Object.keys(slots).map(Number).filter(function (k) { return slots[k] > 0; }).sort(function (a, b) { return a - b; });
		if (!keys.length) {
			sec.appendChild(el('p', 'empty', items.length ? 'No sale times for this product.' : (d.is_today ? 'No sales yet today.' : 'No sales on this day.')));
			return sec;
		}

		// Show whole hours around the sales, at least 2 hours.
		var perHour = 60 / bm;
		var first = Math.floor(keys[0] / perHour) * perHour;
		var last = Math.ceil((keys[keys.length - 1] + 1) / perHour) * perHour;
		if (last - first < 2 * perHour) last = Math.min(24 * perHour, first + 2 * perHour);
		if (last - first < 2 * perHour) first = Math.max(0, last - 2 * perHour);
		var n = last - first;
		var max = 0, busiest = keys[0], total = 0;
		keys.forEach(function (k) { total += slots[k]; if (slots[k] > max) { max = slots[k]; busiest = k; } });

		var step = niceStep(max), top = Math.max(step, Math.ceil(max / step) * step);
		var W = 1000, H = 260, L = 0, R = 0, T = 10, Bm = 0;
		var pw = W - L - R, phh = H - T - Bm, bw = pw / n;
		var g = svg('svg', { viewBox: '0 0 ' + W + ' ' + H, class: 'tl-chart', role: 'img', preserveAspectRatio: 'none',
			'aria-label': (chosen ? chosen.name : 'All products') + ': ' + num(total) + ' sold between ' + clock(first * bm) + ' and ' + clock(last * bm) });
		for (var v = 0; v <= top; v += step) {
			var y = T + phh - v / top * phh;
			g.appendChild(svg('line', { x1: L, x2: W - R, y1: y, y2: y, class: v ? 'grid' : 'base' }));
		}
		var hours = n / perHour, every = hours > 12 ? 3 : hours > 6 ? 2 : 1;
		for (var s = first; s <= last; s += perHour) {
			var x = L + (s - first) * bw;
			g.appendChild(svg('line', { x1: x, x2: x, y1: T + phh, y2: T + phh + 4, class: 'tick' }));
		}
		var bars = svg('g', { class: 'bars' });
		keys.forEach(function (k) {
			var h = Math.max(2, slots[k] / top * phh), x = L + (k - first) * bw;
			var gap = Math.min(2, bw * 0.25);
			var r = Math.min(4, (bw - gap) / 2, h);
			var x0 = x + gap / 2, x1 = x + bw - gap / 2, yb = T + phh, yt = yb - h;
			// Rounded top, square at the baseline.
			bars.appendChild(svg('path', {
				d: 'M' + x0 + ',' + yb + 'V' + (yt + r) + 'Q' + x0 + ',' + yt + ' ' + (x0 + r) + ',' + yt + 'H' + (x1 - r) + 'Q' + x1 + ',' + yt + ' ' + x1 + ',' + (yt + r) + 'V' + yb + 'Z',
				class: 'bar'
			}));
		});
		g.appendChild(bars);

		// HTML labels (an SVG stretched to fit would squash text).
		var wrap = el('div', 'tl-wrap');
		var plot = el('div', 'tl-plot');
		plot.appendChild(g);
		var yl = el('div', 'tl-y');
		for (var v2 = step; v2 <= top; v2 += step) {
			var lab = el('span', '', num(v2)); lab.style.top = ((T + phh - v2 / top * phh) / H * 100) + '%'; yl.appendChild(lab);
		}
		var xl = el('div', 'tl-x');
		for (var s2 = first; s2 <= last; s2 += perHour * every) {
			var lx = el('span', '', clock(s2 * bm)); lx.style.left = ((L + (s2 - first) * bw) / W * 100) + '%'; if (s2 === first) lx.style.transform = 'none'; else if (s2 + perHour * every > last && s2 === last) lx.style.transform = 'translateX(-100%)'; xl.appendChild(lx);
		}
		plot.appendChild(xl);
		wrap.appendChild(yl);
		wrap.appendChild(plot);

		// Hover / tap a slot to see its count.
		var tip = el('div', 'tl-tip'); tip.hidden = true; plot.appendChild(tip);
		var hl = el('div', 'tl-hl'); hl.hidden = true; plot.appendChild(hl);
		function show(ev) {
			var rect = g.getBoundingClientRect();
			var px = (ev.clientX - rect.left) / rect.width * W;
			var k = first + Math.floor((px - L) / bw);
			if (px < L || k < first || k >= last) { hide(); return; }
			var q = slots[k] || 0;
			tip.textContent = '';
			tip.appendChild(el('strong', '', num(q) + ' sold'));
			tip.appendChild(el('span', '', clock(k * bm, true) + '–' + clock((k + 1) * bm, true)));
			tip.hidden = false; hl.hidden = false;
			var cx = (L + (k - first + 0.5) * bw) / W * 100;
			hl.style.left = ((L + (k - first) * bw) / W * 100) + '%';
			hl.style.width = (bw / W * 100) + '%';
			tip.style.left = Math.min(85, Math.max(15, cx)) + '%';
		}
		function hide() { tip.hidden = true; hl.hidden = true; }
		plot.addEventListener('pointermove', show);
		plot.addEventListener('pointerdown', show);
		plot.addEventListener('pointerleave', function (ev) { if (ev.pointerType === 'mouse') hide(); });
		sec.appendChild(wrap);

		sec.appendChild(el('p', 'note', num(total) + ' sold · busiest ' + clock(busiest * bm, true) + '–' + clock((busiest + 1) * bm, true) + ' (' + num(max) + ') · each bar is ' + bm + ' minutes'));
		return sec;
	}

	load();
})();
