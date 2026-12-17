/* Concession Menu Board: phone control page for volunteers. */
(function () {
	'use strict';

	var B = window.CMB_MANAGE;
	var app = document.getElementById('app');
	var data = { version: '', categories: [], items: [] };
	var ui = { filter: 'all', q: '', sheet: null, busy: {}, reorder: false };
	var pollTimer = null;

	/* ---------------- api ---------------- */

	function api(method, path, body) {
		return fetch(B.api + path, {
			method: method,
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'X-WP-Nonce': B.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) {
					if (j && (j.code === 'rest_cookie_invalid_nonce' || r.status === 401)) {
						toast('Your login expired. Reloading…', true);
						setTimeout(function () { location.reload(); }, 1500);
					}
					var err = new Error(j && j.message ? j.message : 'Something went wrong (' + r.status + ')');
					throw err;
				}
				return j;
			});
		});
	}

	function load() {
		return api('GET', 'items').then(function (j) {
			data = j;
			render();
		});
	}

	function poll() {
		clearTimeout(pollTimer);
		pollTimer = setTimeout(function () {
			if (document.hidden) return poll();
			api('GET', 'version').then(function (v) {
				// Someone else changed something: refresh, unless a form is open.
				if (v.version !== data.version && !ui.sheet && !ui.dragging && !Object.keys(ui.busy).length) return load();
			}).catch(function () {}).then(poll);
		}, 5000);
	}
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden && !ui.sheet) load().catch(function () {});
	});

	/* ---------------- helpers ---------------- */

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function money(cents) {
		if (cents == null || cents === '') return '';
		cents = Number(cents);
		return '$' + (cents % 100 === 0 ? String(cents / 100) : (cents / 100).toFixed(2));
	}

	function parseMoney(str) {
		str = String(str || '').replace(/[^0-9.]/g, '');
		if (str === '') return null;
		var n = Math.round(parseFloat(str) * 100);
		return isNaN(n) ? null : n;
	}

	function byId(id) {
		for (var i = 0; i < data.items.length; i++) if (data.items[i].id === id) return data.items[i];
		return null;
	}

	function onBoard(i) { return !i.hidden && !i.square_removed; }

	var toastTimer;
	function toast(msg, bad) {
		var t = document.getElementById('toast');
		if (!t) {
			t = document.createElement('div');
			t.id = 'toast';
			document.body.appendChild(t);
		}
		t.textContent = msg;
		t.className = 'show' + (bad ? ' bad' : '');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { t.className = ''; }, 3000);
	}

	/* ---------------- render ---------------- */

	function visibleItems() {
		var q = ui.q.trim().toLowerCase();
		if (ui.reorder) return data.items.slice();
		return data.items.filter(function (i) {
			if (q && i.name.toLowerCase().indexOf(q) === -1) return false;
			if (ui.filter === 'board') return onBoard(i);
			if (ui.filter === 'soldout') return onBoard(i) && i.sold_out;
			if (ui.filter === 'off') return !onBoard(i);
			return true;
		});
	}

	function render() {
		var counts = {
			board: data.items.filter(onBoard).length,
			soldout: data.items.filter(function (i) { return onBoard(i) && i.sold_out; }).length,
			off: data.items.filter(function (i) { return !onBoard(i); }).length,
			all: data.items.length
		};
		var items = visibleItems();
		var groups = {};
		items.forEach(function (i) { (groups[i.category_id || 0] = groups[i.category_id || 0] || []).push(i); });
		var cats = data.categories.concat([{ id: 0, name: 'No section' }]);

		var h = '';
		h += '<header class="top"><h1>Menu Board</h1><button class="link" data-act="menu" aria-label="More">⋯</button></header>';
		if (ui.reorder) {
			h += '<div class="bar reorder-bar"><p>Drag <b>≡</b> to change the order on the screens.</p><button class="btn" data-act="reorder-done">Done</button></div>';
		} else {
		h += '<div class="bar">';
		h += '<input type="search" id="q" placeholder="Search items" value="' + esc(ui.q) + '" autocomplete="off">';
		h += '<div class="chips">';
		[['all', 'All'], ['board', 'On screens'], ['off', 'Off screens'], ['soldout', 'Sold out']].forEach(function (f) {
			h += '<button class="chip' + (ui.filter === f[0] ? ' on' : '') + '" data-act="filter" data-f="' + f[0] + '">' + f[1] + ' <b>' + counts[f[0]] + '</b></button>';
		});
		h += '</div></div>';
		}

		h += '<main' + (ui.reorder ? ' class="is-reorder"' : '') + '>';
		if (!items.length) {
			h += '<p class="empty">' + (ui.q ? 'No items match.' : ui.filter === 'soldout' ? 'Nothing is sold out.' : 'No items here.') + '</p>';
		}
		cats.forEach(function (c) {
			var list = groups[c.id];
			if (!list) return;
			h += '<section><h2>' + esc(c.name) + '</h2><ul data-cat="' + c.id + '">';
			list.forEach(function (i) {
				var state = !onBoard(i) ? 'off' : i.sold_out ? 'out' : 'in';
				h += '<li class="row ' + state + '" data-id="' + i.id + '">';
				if (ui.reorder) {
					h += '<span class="info"><span class="name">' + esc(i.name) + '</span><span class="meta">' + esc(money(i.price_cents) || 'No price') + (onBoard(i) ? '' : ' · off the screens') + '</span></span>';
					h += '<span class="handle" aria-label="Drag to reorder">≡</span></li>';
					return;
				}
				h += '<button class="switch' + (onBoard(i) ? ' is-on' : '') + '" role="switch" aria-checked="' + onBoard(i) + '" aria-label="Show ' + esc(i.name) + ' on the screens" data-act="board" data-id="' + i.id + '"' + (ui.busy[i.id] || i.square_removed ? ' disabled' : '') + '><span></span></button>';
				h += '<button class="info" data-act="edit" data-id="' + i.id + '"><span class="name">' + esc(i.name) + '</span>';
				h += '<span class="meta">' + esc(money(i.price_cents) || 'No price');
				if (i.square_removed) h += ' · removed from Square';
				else if (i.hidden) h += ' · off the screens';
				h += '</span></button>';
				if (onBoard(i)) {
					h += '<button class="toggle ' + (i.sold_out ? 'is-out' : 'is-in') + '" data-act="sold" data-id="' + i.id + '"' + (ui.busy[i.id] ? ' disabled' : '') + '>' + (i.sold_out ? 'SOLD OUT' : 'Available') + '</button>';
				}
				h += '</li>';
			});
			h += '</ul></section>';
		});
		h += '</main>';

		h += '<footer class="actions"' + (ui.reorder ? ' hidden' : '') + '>';
		h += '<button class="btn" data-act="add">+ Add item</button>';
		h += '<button class="btn ghost" data-act="reorder">Reorder</button>';
		h += '<button class="btn ghost" data-act="reset"' + (counts.soldout ? '' : ' disabled') + '>Clear sold out</button>';
		h += '</footer>';

		if (ui.sheet) h += renderSheet();

		var q = document.activeElement && document.activeElement.id === 'q';
		var scroll = window.scrollY;
		app.innerHTML = h;
		if (q) {
			var input = document.getElementById('q');
			input.focus();
			input.setSelectionRange(input.value.length, input.value.length);
		}
		window.scrollTo(0, scroll);
	}

	function sectionOptions(selected) {
		var h = '<option value="0">No section</option>';
		data.categories.forEach(function (c) {
			h += '<option value="' + c.id + '"' + (c.id === selected ? ' selected' : '') + '>' + esc(c.name) + '</option>';
		});
		return h;
	}

	function photoBlock(i, kind, title, id, thumb, squareThumb) {
		var h = '<div class="photo"><p class="label-sm">' + title + '</p>';
		var shown = thumb || (!id && kind === 'landscape' ? squareThumb : null);
		if (shown) h += '<img class="' + kind + '" src="' + esc(shown) + '" alt="">';
		else h += '<div class="photo-none ' + kind + '">No photo</div>';
		h += '<div class="photo-btns"><label class="btn ghost photo-pick">' + (id ? 'Change' : 'Add photo') + '<input type="file" accept="image/*" data-act-file="photo" data-kind="' + kind + '" data-id="' + i.id + '" hidden></label>';
		if (id) h += '<button type="button" class="btn ghost" data-act="photo-remove" data-kind="' + kind + '" data-id="' + i.id + '">Remove</button>';
		if (!id && kind === 'landscape' && squareThumb) h += '<span class="hint small">Square photo</span>';
		return h + '</div></div>';
	}

	function renderSheet() {
		var s = ui.sheet;
		var h = '<div class="scrim" data-act="close"></div><div class="sheet" role="dialog" aria-modal="true">';

		if (s.type === 'menu') {
			h += '<h3>' + esc(B.user) + '</h3>';
			if (B.screens.length) {
				h += '<p class="label">Screens</p><ul class="screens">';
				B.screens.forEach(function (sc) {
					h += '<li><a href="' + esc(sc.url) + '" target="_blank" rel="noopener">' + esc(sc.name) + '</a>';
					if (B.canManage) h += ' <a class="small" href="' + esc(sc.edit) + '">edit</a>';
					h += '</li>';
				});
				h += '</ul>';
			}
			if (B.canManage) {
				h += '<button class="btn wide" data-act="sync">Sync prices from Square</button>';
				if (B.lastSync && B.lastSync.message) h += '<p class="hint">' + esc(B.lastSync.message) + '</p>';
				h += '<a class="btn ghost wide" href="' + esc(B.admin) + '">Open WordPress admin</a>';
			}
			if (B.sales) h += '<a class="btn ghost wide" href="' + esc(B.sales) + '">Sales tally</a>';
			h += '<a class="btn ghost wide" href="' + esc(B.logout) + '">Log out</a>';
			h += '<button class="btn ghost wide" data-act="close">Close</button></div>';
			return h;
		}

		var i = s.type === 'edit' ? byId(s.id) : null;
		if (s.type === 'edit' && !i) return '';
		var isSquare = i && i.source === 'square';
		h += '<h3>' + (i ? 'Edit item' : 'Add item') + '</h3>';
		h += '<form id="sheet-form">';
		h += '<label>Name<input name="name" required value="' + esc(i ? i.name : '') + '"></label>';
		if (isSquare && i.name_override) h += '<button type="button" class="small link" data-act="reset-name" data-id="' + i.id + '">Use Square name: ' + esc(i.square_name) + '</button>';
		h += '<label>Price<input name="price" inputmode="decimal" placeholder="e.g. 3.50" value="' + esc(i && i.price_cents != null ? (i.price_cents / 100).toFixed(2) : '') + '"></label>';
		if (isSquare && i.price_override) h += '<button type="button" class="small link" data-act="reset-price" data-id="' + i.id + '">Use Square price: ' + esc(money(i.square_price_cents) || 'none') + '</button>';
		h += '<label>Section<select name="category_id">' + sectionOptions(i ? i.category_id : (data.categories[0] || {}).id) + '</select></label>';
		h += '<label>Short description (optional)<input name="description" value="' + esc(i ? i.description : '') + '"></label>';
		if (i) {
			h += photoBlock(i, 'landscape', 'Landscape photo (horizontal TVs)', i.image_id, i.image_thumb, i.square_image);
			h += photoBlock(i, 'portrait', 'Portrait photo (vertical TVs)', i.image_portrait_id, i.image_portrait_thumb, null);
			h += '<p class="hint">Each TV uses the photo that matches its shape, or the other one if only one is set. Large photos look best: 1920 pixels or more on the long side.</p>';
		}
		if (i) {
			h += '<label class="check"><input type="checkbox" name="on_board"' + (i.hidden ? '' : ' checked') + '> Show on the screens</label>';
			h += '<label class="check"><input type="checkbox" name="sold_out"' + (i.sold_out ? ' checked' : '') + '> Sold out</label>';
			if (i.square_removed) h += '<p class="hint">This item is no longer in Square, so it stays off the screens.</p>';
			if (isSquare) h += '<p class="hint">From Square. Changing the name or price here keeps your change on future syncs.</p>';
		}
		h += '<div class="row-btns"><button type="button" class="btn ghost" data-act="close">Cancel</button><button class="btn" type="submit">Save</button></div>';
		if (i) h += '<button type="button" class="btn danger wide" data-act="remove" data-id="' + i.id + '">' + (isSquare ? 'Take off the screens' : 'Delete item') + '</button>';
		h += '</form></div>';
		return h;
	}

	/* ---------------- actions ---------------- */

	function patch(id, changes, okMsg) {
		ui.busy[id] = true;
		return api('PATCH', 'items/' + id, changes).then(function (item) {
			for (var k = 0; k < data.items.length; k++) if (data.items[k].id === id) data.items[k] = item;
			delete ui.busy[id];
			if (okMsg) toast(okMsg);
			return item;
		}, function (e) {
			delete ui.busy[id];
			toast(e.message, true);
			throw e;
		}).then(function (item) {
			refreshVersion();
			render();
			return item;
		}, function () { render(); });
	}

	function refreshVersion() {
		api('GET', 'version').then(function (v) { data.version = v.version; }).catch(function () {});
	}

	app.addEventListener('input', function (e) {
		if (e.target.id === 'q') {
			ui.q = e.target.value;
			render();
		}
	});

	app.addEventListener('change', function (e) {
		var input = e.target;
		if (input.getAttribute('data-act-file') !== 'photo' || !input.files || !input.files[0]) return;
		var id = parseInt(input.getAttribute('data-id'), 10);
		var file = input.files[0];
		var label = input.closest('.photo-pick');
		if (label) label.firstChild.textContent = 'Uploading…';
		var form = new FormData();
		form.append('file', file, file.name);
		form.append('title', (byId(id) || {}).name || file.name);
		fetch(B.mediaApi, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': B.nonce }, body: form })
			.then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'Upload failed'); return j; }); })
			.then(function (media) {
				ui.sheet = { type: 'edit', id: id };
				var change = input.getAttribute('data-kind') === 'portrait' ? { image_portrait_id: media.id } : { image_id: media.id };
				return patch(id, change, 'Photo saved');
			})
			.catch(function (err) { toast(err.message, true); render(); });
	});

	app.addEventListener('submit', function (e) {
		e.preventDefault();
		var f = e.target;
		var s = ui.sheet;
		var changes = {
			name: f.name.value.trim(),
			price_cents: parseMoney(f.price.value),
			category_id: parseInt(f.category_id.value, 10) || null,
			description: f.description.value.trim()
		};
		if (!changes.name) return toast('Please enter a name.', true);
		var btn = f.querySelector('[type=submit]');
		btn.disabled = true;
		if (s.type === 'add') {
			api('POST', 'items', changes).then(function (item) {
				data.items.push(item);
				ui.sheet = null;
				toast('Added ' + item.name);
				refreshVersion();
				render();
			}, function (err) { btn.disabled = false; toast(err.message, true); });
			return;
		}
		var i = byId(s.id);
		if (changes.name === i.name) delete changes.name;
		if (changes.price_cents === i.price_cents) delete changes.price_cents;
		changes.hidden = !f.on_board.checked;
		changes.sold_out = f.sold_out.checked;
		ui.sheet = null;
		patch(i.id, changes, 'Saved');
	});

	app.addEventListener('click', function (e) {
		var t = e.target.closest('[data-act]');
		if (!t) return;
		var act = t.getAttribute('data-act');
		var id = parseInt(t.getAttribute('data-id'), 10);
		var i = id ? byId(id) : null;

		if (act === 'reorder') { ui.sheet = null; ui.reorder = true; render(); window.scrollTo(0, 0); }
		if (act === 'reorder-done') { ui.reorder = false; render(); }
		if (act === 'filter') { ui.filter = t.getAttribute('data-f'); render(); }
		if (act === 'menu') { ui.sheet = { type: 'menu' }; render(); }
		if (act === 'add') { ui.sheet = { type: 'add' }; render(); focusFirst(); }
		if (act === 'edit') { ui.sheet = { type: 'edit', id: id }; render(); }
		if (act === 'close') { e.preventDefault(); ui.sheet = null; render(); }

		if (act === 'sold' && i) {
			// Show the change immediately; undo if the server says no.
			var next = !i.sold_out;
			i.sold_out = next;
			patch(id, { sold_out: next }, i.name + (next ? ' is sold out' : ' is available again')).then(function (item) {
				if (!item) { i.sold_out = !next; render(); }
			});
			render();
		}
		if (act === 'board' && i) {
			var show = !onBoard(i);
			i.hidden = !show;
			patch(id, { hidden: !show }, i.name + (show ? ' is on the screens' : ' is off the screens')).then(function (item) {
				if (!item) { i.hidden = show; render(); }
			});
			render();
		}

		if (act === 'photo-remove' && i) {
			ui.sheet = { type: 'edit', id: id };
			patch(id, t.getAttribute('data-kind') === 'portrait' ? { image_portrait_id: 0 } : { image_id: 0 }, 'Photo removed');
		}
		if (act === 'reset-name' && i) { ui.sheet = null; patch(id, { reset_name: true }, 'Name reset'); }
		if (act === 'reset-price' && i) { ui.sheet = null; patch(id, { reset_price: true }, 'Price reset'); }

		if (act === 'remove' && i) {
			var square = i.source === 'square';
			if (!window.confirm(square ? 'Take "' + i.name + '" off the screens? You can turn it back on with its switch.' : 'Delete "' + i.name + '"? This cannot be undone.')) return;
			ui.sheet = null;
			api('DELETE', 'items/' + id).then(function (res) {
				if (res.removed) data.items = data.items.filter(function (x) { return x.id !== id; });
				else i.hidden = true;
				toast(square ? 'Taken off the screens' : 'Deleted');
				refreshVersion();
				render();
			}, function (err) { toast(err.message, true); render(); });
		}

		if (act === 'reset') {
			if (!window.confirm('Mark every item as available again?')) return;
			api('POST', 'sold-out/reset').then(function (r) {
				toast(r.cleared + ' item' + (r.cleared === 1 ? '' : 's') + ' available again');
				return load();
			}, function (err) { toast(err.message, true); });
		}

		if (act === 'sync') {
			t.disabled = true;
			t.textContent = 'Syncing…';
			api('POST', 'sync').then(function (r) {
				B.lastSync = r;
				ui.sheet = null;
				toast(r.message);
				return load();
			}, function (err) {
				t.disabled = false;
				t.textContent = 'Sync prices from Square';
				toast(err.message, true);
			});
		}
	});

	function focusFirst() {
		var input = app.querySelector('.sheet input[name=name]');
		if (input) input.focus();
	}

	/* ---------------- drag to reorder (works with touch and mouse) ---------------- */

	var drag = null;

	app.addEventListener('pointerdown', function (e) {
		var handle = e.target.closest('.handle');
		if (!handle || !ui.reorder) return;
		e.preventDefault();
		var li = handle.closest('li');
		var rect = li.getBoundingClientRect();
		var ph = document.createElement('li');
		ph.className = 'row placeholder';
		ph.style.height = rect.height + 'px';
		li.parentNode.insertBefore(ph, li);
		li.classList.add('dragging');
		li.style.width = rect.width + 'px';
		li.style.top = rect.top + 'px';
		li.style.left = rect.left + 'px';
		document.body.appendChild(li);
		drag = { li: li, ph: ph, list: ph.parentNode, offset: e.clientY - rect.top, id: e.pointerId };
		ui.dragging = true;
		try { handle.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
	});

	document.addEventListener('pointermove', function (e) {
		if (!drag || e.pointerId !== drag.id) return;
		e.preventDefault();
		drag.li.style.top = (e.clientY - drag.offset) + 'px';
		var rows = Array.prototype.filter.call(drag.list.children, function (n) { return n !== drag.ph; });
		var before = null;
		for (var k = 0; k < rows.length; k++) {
			var r = rows[k].getBoundingClientRect();
			if (e.clientY < r.top + r.height / 2) { before = rows[k]; break; }
		}
		drag.list.insertBefore(drag.ph, before);
		// Scroll the page when dragging near the edges.
		if (e.clientY < 90) window.scrollBy(0, -12);
		else if (e.clientY > window.innerHeight - 60) window.scrollBy(0, 12);
	}, { passive: false });

	function endDrag(e) {
		if (!drag || (e && e.pointerId !== drag.id)) return;
		var d = drag;
		drag = null;
		d.li.classList.remove('dragging');
		d.li.style.width = d.li.style.top = d.li.style.left = '';
		d.list.insertBefore(d.li, d.ph);
		d.list.removeChild(d.ph);
		ui.dragging = false;
		var ids = Array.prototype.map.call(d.list.querySelectorAll('li[data-id]'), function (n) { return parseInt(n.getAttribute('data-id'), 10); });
		saveOrder(ids);
	}
	document.addEventListener('pointerup', endDrag);
	document.addEventListener('pointercancel', endDrag);

	function saveOrder(ids) {
		ids.forEach(function (id, n) { var it = byId(id); if (it) it.order = (n + 1) * 10; });
		data.items.sort(function (a, b) { return a.order - b.order || a.name.localeCompare(b.name); });
		api('POST', 'reorder', { ids: ids }).then(function () {
			toast('Order saved');
			refreshVersion();
		}, function (err) {
			toast(err.message, true);
			load();
		});
	}

	load().then(poll, function (e) {
		app.innerHTML = '<p class="loading">Could not load the menu: ' + esc(e.message) + '<br><button class="btn" onclick="location.reload()">Try again</button></p>';
	});
})();
