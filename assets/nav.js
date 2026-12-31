/* Concession Menu Board: the ☰ menu (top left) shared by the phone pages:
 * menu board, sales tally, and the check-in and inventory pages of our other plugins.
 * Reads window.CMB_NAV = { current, user, links: [{ id, label, url }], logout }.
 * Pages put CMBNav.button() in their header; the menu itself lives outside
 * #app so it survives the pages re-rendering. */
(function () {
	'use strict';
	var N = window.CMB_NAV;
	var menu = null;
	var ICON = '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6.5h16M4 12h16M4 17.5h16"/></svg>';

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function build() {
		var h = '<div class="cmb-nav-scrim" data-cmb-nav-close></div><nav class="cmb-nav-menu" aria-label="Pages">';
		if (N.user) h += '<p class="cmb-nav-user">Signed in as <b>' + esc(N.user) + '</b></p>';
		N.links.forEach(function (l) {
			var here = l.id === N.current;
			h += '<a class="cmb-nav-item' + (here ? ' is-here' : '') + '" href="' + esc(l.url) + '"' + (here ? ' aria-current="page"' : '') + '>' + esc(l.label) + (here ? '<span class="cmb-nav-check" aria-hidden="true">✓</span>' : '') + '</a>';
		});
		if (N.logout) h += '<hr><a class="cmb-nav-item" href="' + esc(N.logout) + '">Log out</a>';
		var el = document.createElement('div');
		el.className = 'cmb-nav';
		el.innerHTML = h + '</nav>';
		return el;
	}

	function sync() {
		var open = !!menu;
		Array.prototype.forEach.call(document.querySelectorAll('[data-cmb-nav]'), function (b) { b.setAttribute('aria-expanded', open); });
	}
	function open(btn) {
		if (menu) return;
		menu = build();
		// Drop down from the button, wherever the page's header put it.
		var r = btn.getBoundingClientRect();
		var box = menu.querySelector('.cmb-nav-menu');
		box.style.top = Math.round(r.bottom + 6) + 'px';
		var width = document.documentElement.clientWidth;
		if (r.left + r.width / 2 < width / 2) box.style.left = Math.max(8, Math.round(r.left)) + 'px';
		else box.style.right = Math.max(8, Math.round(width - r.right)) + 'px'; // Volunteer Sign Up before 0.10.0 has it on the right.
		document.body.appendChild(menu);
		sync();
		var first = menu.querySelector('.cmb-nav-item');
		if (first) first.focus({ preventScroll: true });
	}
	function close() {
		if (!menu) return;
		menu.remove();
		menu = null;
		sync();
	}

	document.addEventListener('click', function (e) {
		if (!N) return;
		var btn = e.target.closest('[data-cmb-nav]');
		if (btn) { e.preventDefault(); if (menu) close(); else open(btn); return; }
		if (e.target.closest('[data-cmb-nav-close]')) close();
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

	window.CMBNav = {
		// Header button markup; empty when there's nothing to show.
		button: function () {
			if (!N || (!N.links.length && !N.logout)) return '';
			return '<button type="button" class="cmb-nav-btn" data-cmb-nav aria-haspopup="true" aria-expanded="' + !!menu + '" aria-label="Menu">' + ICON + '</button>';
		},
		close: close
	};
})();
