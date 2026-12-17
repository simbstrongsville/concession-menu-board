/* Concession Menu Board: live sales tally page. Reads /wp-json/cmb/v1/sales. */
(function () {
	'use strict';
	var B = window.CMB_SALES;
	var app = document.getElementById('app');
	var params = new URLSearchParams(location.search);
	var state = {
		date: params.get('date') || '',          // '' = today
		location: localStorage.getItem('cmb-sales-location') || 'board',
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
		var url = B.api + (B.api.indexOf('?') < 0 ? '?' : '&') + 'date=' + encodeURIComponent(state.date) + '&location=' + encodeURIComponent(state.location) + (B.key ? '&key=' + encodeURIComponent(B.key) : '') + '&_=' + Date.now();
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
				if (j.location !== state.location) state.location = j.location;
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

	function render() {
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
		if (d.choices && d.choices.length > 1) {
			var sel = el('select', 'loc'); sel.setAttribute('aria-label', 'Square location');
			d.choices.forEach(function (c) {
				var o = el('option', '', c.label); o.value = c.key; if (c.key === d.location) o.selected = true; sel.appendChild(o);
			});
			sel.onchange = function () { state.location = sel.value; localStorage.setItem('cmb-sales-location', sel.value); load(); };
			controls.appendChild(sel);
		} else if (d.location_label) {
			controls.appendChild(el('span', 'loc-name', d.location_label));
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
		app.appendChild(main);

		var foot = el('footer', 'foot');
		if (B.back) { var a = el('a', '', '← Phone control'); a.href = B.back; foot.appendChild(a); }
		if (B.logout) { var lo = el('a', '', 'Log out'); lo.href = B.logout; foot.appendChild(lo); }
		foot.appendChild(el('span', 'src', 'From Square, card amounts before tips'));
		app.appendChild(foot);
	}

	load();
})();
