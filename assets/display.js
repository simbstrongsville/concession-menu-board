/* Concession Menu Board: TV screen renderer.
 *
 * - Renders the menu or media slideshow from the screen payload.
 * - Polls a tiny version endpoint and re-renders in place when anything changes.
 * - Keeps the last good data in localStorage and photos/videos in the Cache
 *   API, so the screen keeps running if the network drops (the service worker
 *   covers a reboot with no network).
 */
(function () {
	'use strict';

	var boot = window.CMB_BOOT;
	var root = document.getElementById('cmb-root');
	var statusEl = document.getElementById('cmb-status');
	var STORE_KEY = 'cmb-screen-' + boot.slug;
	var MEDIA_CACHE = 'cmb-media';
	var hasCaches = 'caches' in window;

	var state = pickNewest(boot.initial, readStored());
	var lastOk = Date.now();
	var slideTimer = null;
	var slideIndex = -1;
	var renderedKey = '';
	var closedClass = '';
	// Vary where each photo zooms toward so it doesn't feel repetitive.
	var ZOOM_ORIGINS = ['50% 50%', '30% 40%', '70% 40%', '40% 65%', '60% 60%'];

	/* ---------------- data ---------------- */

	function versionTime(p) {
		var v = p && p.version ? String(p.version) : '';
		return parseInt(v.split('-')[0], 10) || 0;
	}

	function pickNewest(a, b) {
		if (!b) return a;
		if (!a) return b;
		return versionTime(b) > versionTime(a) ? b : a;
	}

	function readStored() {
		try {
			return JSON.parse(localStorage.getItem(STORE_KEY) || 'null');
		} catch (e) {
			return null;
		}
	}

	function store(p) {
		try {
			localStorage.setItem(STORE_KEY, JSON.stringify(p));
		} catch (e) { /* storage full: not fatal */ }
	}

	function getJSON(url) {
		var sep = url.indexOf('?') === -1 ? '?' : '&';
		var ctrl = 'AbortController' in window ? new AbortController() : null;
		var t = setTimeout(function () { if (ctrl) ctrl.abort(); }, 8000);
		return fetch(url + sep + '_=' + Date.now(), {
			cache: 'no-store',
			credentials: 'omit',
			signal: ctrl ? ctrl.signal : undefined
		}).then(function (r) {
			clearTimeout(t);
			if (!r.ok) throw new Error('HTTP ' + r.status);
			return r.json();
		}, function (e) {
			clearTimeout(t);
			throw e;
		});
	}

	function poll() {
		getJSON(boot.versionApi)
			.then(function (v) {
				if (v.version === state.version) return null;
				return getJSON(boot.screenApi);
			})
			.then(function (p) {
				online();
				if (!p) return;
				if (p.asset_version !== state.asset_version) {
					// Plugin was updated: load the new page code (only while online).
					store(p);
					location.reload();
					return;
				}
				state = p;
				store(p);
				render();
			})
			.catch(offline)
			.then(function () { setTimeout(poll, boot.pollMs); });
	}

	function online() {
		lastOk = Date.now();
		statusEl.className = '';
	}

	function offline() {
		// Only show the small marker after 15s, so a blip doesn't flash it.
		if (Date.now() - lastOk > 15000) statusEl.className = 'is-offline';
	}

	/* ---------------- helpers ---------------- */

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text != null) n.textContent = text;
		return n;
	}

	function applyBrand(b) {
		var s = document.documentElement.style;
		s.setProperty('--cmb-bg', b.bg);
		s.setProperty('--cmb-panel', b.panel);
		s.setProperty('--cmb-text', b.text);
		s.setProperty('--cmb-accent', b.accent);
		s.setProperty('--cmb-soldout', b.soldout);
	}

	function render() {
		applyBrand(state.brand);
		document.body.className = 'cmb-screen cmb-type-' + state.screen.type + (state.blackout ? ' cmb-blackout' : '');
		if (state.blackout) {
			renderClosed();
			return;
		}
		if (state.screen.type === 'media') {
			renderMedia();
		} else {
			renderMenu();
		}
	}

	/* ---------------- closed (phone page "Show closed screens") ---------------- */

	// Menu TVs show the "Sorry we're closed" picture (Settings, or the built-in
	// sign) as big as it fits on black; photo TVs show the logo the same way.
	// With neither, a red text sign. Turning it off re-renders from scratch.
	function renderClosed() {
		stopSlides();
		var pic = state.screen.type === 'media' ? state.brand.logo : state.brand.closed_image;
		var portrait = window.innerHeight > window.innerWidth;
		var key = JSON.stringify(['closed', pic, portrait]);
		cacheMedia([state.brand.closed_image, state.brand.logo]);
		if (key === renderedKey) {
			// render() just reset the body classes: put this screen's back.
			if (closedClass) document.body.className += ' ' + closedClass;
			return;
		}
		renderedKey = key;
		root.innerHTML = '';
		if (pic) {
			closedClass = 'cmb-closed-pic';
			document.body.className += ' ' + closedClass;
			var box = el('div', 'cmb-closed cmb-closed-pic-box' + (state.screen.type === 'media' ? ' is-logo' : ''));
			var img = el('img', 'cmb-closed-img');
			img.alt = '';
			// Never leave a black screen: if the picture can't load, show the sign.
			img.onerror = function () { if (img.parentNode && state.blackout) closedSign(); };
			// Plain src (not a blob from our cache): the service worker hands out
			// the saved copy offline, and this also works for pictures on another
			// domain (a CDN), whose saved copy can't be read from the page.
			img.src = pic;
			box.appendChild(img);
			root.appendChild(box);
			return;
		}
		closedSign();
	}

	function closedSign() {
		root.innerHTML = '';
		document.body.className = document.body.className.replace(' cmb-closed-pic', '') + ' cmb-closed-sign';
		closedClass = 'cmb-closed-sign';
		var sign = el('div', 'cmb-closed cmb-closed-sign-box');
		var text = el('div', 'cmb-closed-text', 'Sorry we\'re closed');
		sign.appendChild(text);
		root.appendChild(sign);
		fitClosed(sign, text);
		if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { if (text.parentNode) fitClosed(sign, text); });
	}

	// Largest font size where the words fit without breaking inside a word.
	function fitClosed(box, text) {
		var lo = 10, hi = Math.max(window.innerWidth, window.innerHeight);
		var cs = getComputedStyle(box);
		var maxW = box.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
		var maxH = box.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
		for (var k = 0; k < 18; k++) {
			var mid = (lo + hi) / 2;
			text.style.fontSize = mid + 'px';
			if (text.scrollWidth <= text.clientWidth && text.clientWidth <= maxW + 1 && text.offsetHeight <= maxH) lo = mid; else hi = mid;
		}
		text.style.fontSize = Math.floor(lo * 0.98) + 'px';
	}

	/* ---------------- menu screen ---------------- */

	function renderMenu() {
		stopSlides();
		var portrait = window.innerHeight > window.innerWidth;
		var key = JSON.stringify([state.sections, state.screen.headline, state.screen.menu_photos, state.screen.footer, state.brand, portrait]);
		if (key === renderedKey) return;
		renderedKey = key;

		var pics = menuPictures();
		var layout = pics.length ? state.screen.menu_photos : '';
		if (layout) prefetchMedia(pics.map(function (i) { return i.image_tile; }));

		var wrap = el('div', 'cmb-menu' + (layout ? ' has-' + layout : ''));
		// The picture wall sits beside the list (below it on a vertical TV).
		var main = layout === 'wall' ? el('div', 'cmb-list-side') : wrap;
		// Screens with pictures have no logo or headline: a footer instead.
		var withFooter = !!state.screen.menu_photos;
		var head = withFooter ? null : buildHeader();
		if (head) main.appendChild(head);

		// Three equal panels: columns on a landscape TV, rows on a portrait one.
		// With more than three sections, neighbours share a panel.
		var slots = el('div', 'cmb-slots ' + (portrait ? 'is-portrait' : 'is-landscape'));
		var groups = layout === 'wall' && !portrait ? [state.sections] : groupSections(state.sections, 3);
		slots.style.setProperty('--cmb-slot-count', Math.max(1, groups.length));
		groups.forEach(function (group) {
			var slot = el('div', 'cmb-slot');
			group.forEach(function (section) {
				var sec = el('section', 'cmb-section');
				sec.style.flexGrow = String(section.items.length + 2);
				sec.appendChild(el('h2', 'cmb-section-title', section.name));
				var list = el('ul', 'cmb-items');
				section.items.forEach(function (item) {
					var li = el('li', 'cmb-item' + (item.sold_out ? ' is-sold-out' : ''));
					var line = el('div', 'cmb-item-line');
					line.appendChild(el('span', 'cmb-item-name', item.name));
					line.appendChild(el('span', 'cmb-item-dots'));
					line.appendChild(el('span', 'cmb-item-price', item.price_display));
					if (item.sold_out) line.appendChild(el('span', 'cmb-item-badge', 'SOLD OUT'));
					li.appendChild(line);
					if (item.description) li.appendChild(el('span', 'cmb-item-desc', item.description));
					list.appendChild(li);
				});
				sec.appendChild(list);
				slot.appendChild(sec);
			});
			slots.appendChild(slot);
		});
		if (!state.sections.length) {
			slots.appendChild(el('p', 'cmb-empty', 'Menu coming soon'));
		}
		main.appendChild(slots);
		if (layout === 'belt') wrap.appendChild(buildBelt(pics));
		if (layout === 'wall') {
			var body = el('div', 'cmb-wall-body ' + (portrait ? 'is-portrait' : 'is-landscape'));
			body.appendChild(main);
			body.appendChild(el('div', 'cmb-wall'));
			wrap.appendChild(body);
		}
		var foot = withFooter ? buildFooter(portrait) : buildPaymentBar();
		if (foot) wrap.appendChild(foot);

		root.innerHTML = '';
		root.appendChild(wrap);
		if (withFooter && foot) fitFooter(foot);
		fit(slots);
		if (layout === 'wall') buildWall(wrap, pics);
	}

	/* ---------------- pictures on the menu screen ---------------- */

	/* Items to picture: on this screen, not sold out, with a photo. The
	   sections are mixed evenly, so food and drinks take turns on the belt. */
	function menuPictures() {
		var out = [];
		if (!state.screen.menu_photos) return out;
		state.sections.forEach(function (section, s) {
			var have = section.items.filter(function (i) { return !i.sold_out && i.image_tile; });
			have.forEach(function (item, i) {
				out.push({ item: item, at: (i + 0.5) / have.length, s: s, i: i });
			});
		});
		var wall = state.screen.menu_photos === 'wall';
		out.sort(function (a, b) { return (wall ? 0 : a.at - b.at) || a.s - b.s || a.i - b.i; });
		return out.map(function (o) { return o.item; });
	}

	function picture(item) {
		var box = el('div', 'cmb-tile-photo');
		var img = el('img');
		img.alt = '';
		img.decoding = 'async';
		// A photo that can't load shows the name instead of a broken picture.
		img.onerror = function () {
			box.innerHTML = '';
			box.appendChild(el('span', 'cmb-tile-nophoto', item.name));
		};
		img.src = item.image_tile;
		box.appendChild(img);
		return box;
	}

	/* Conveyor belt: one long strip that slides left forever. It holds enough
	   copies of the pictures to look endless and jumps back by exactly one set,
	   which can't be seen. Only "transform" moves, so the Pi stays smooth. */
	var TILE = 32;       // One picture and its gap, in vmin (see .cmb-belt-tile).
	var BELT_SPEED = 8;  // vmin per second: about 4 seconds per picture.
	function buildBelt(pics) {
		var belt = el('div', 'cmb-belt');
		var track = el('div', 'cmb-belt-track');
		var set = pics.length * TILE;
		var copies = Math.ceil(200 / set) + 1;
		for (var c = 0; c < copies; c++) {
			pics.forEach(function (item) {
				var tile = el('div', 'cmb-belt-tile');
				tile.appendChild(picture(item));
				track.appendChild(tile);
			});
		}
		var secs = set / BELT_SPEED;
		track.style.setProperty('--cmb-belt-set', '-' + set + 'vmin');
		track.style.animationDuration = secs + 's';
		// Carry on from the same spot when a price changes, not from the start.
		track.style.animationDelay = '-' + (Date.now() / 1000 % secs).toFixed(2) + 's';
		belt.appendChild(track);
		return belt;
	}

	/* Picture wall: every picture at once, in the rows that make them biggest. */
	function buildWall(wrap, pics) {
		var wall = wrap.querySelector('.cmb-wall');
		var n = pics.length, best = 0, rows = 1;
		for (var r = 1; r <= n; r++) {
			var side = Math.min(wall.clientWidth / Math.ceil(n / r), wall.clientHeight / r);
			if (side > best) { best = side; rows = r; }
		}
		var k = 0;
		for (var y = 0; y < rows; y++) {
			var row = el('div', 'cmb-wall-row');
			var count = Math.ceil((n - k) / (rows - y));
			for (var x = 0; x < count; x++, k++) {
				var tile = el('div', 'cmb-wall-tile');
				tile.appendChild(picture(pics[k]));
				row.appendChild(tile);
			}
			wall.appendChild(row);
		}
	}

	/* With the belt there is less height, so on a horizontal TV a long section
	   may get more columns than a short one. Lists the splits worth trying. */
	function columnSplits(slots) {
		var lists = slots.querySelectorAll('.cmb-items');
		var out = [null];
		if (!lists.length || lists.length !== slots.children.length || !slots.parentNode.classList.contains('has-belt')) return out;
		var cols = [], total = lists.length;
		for (var i = 0; i < lists.length; i++) cols.push(1);
		while (total < 5) {
			var most = 0;
			for (var j = 1; j < cols.length; j++) {
				if (lists[j].children.length / cols[j] > lists[most].children.length / cols[most]) most = j;
			}
			cols[most]++;
			total++;
			out.push(cols.slice());
		}
		return out;
	}

	function applySplit(slots, cols) {
		var lists = slots.querySelectorAll('.cmb-items');
		slots.style.gridTemplateColumns = cols ? cols.map(function (c) { return 'minmax(0, ' + c + 'fr)'; }).join(' ') : '';
		for (var i = 0; i < lists.length; i++) {
			lists[i].style.columns = cols && cols[i] > 1 ? cols[i] + ' auto' : '';
		}
	}

	/* Split sections, in order, into at most n groups with the most even item counts. */
	function groupSections(sections, n) {
		if (sections.length <= n) return sections.map(function (s) { return [s]; });
		var w = sections.map(function (s) { return s.items.length + 2; });
		var sum = function (a, b) { var t = 0; for (var k = a; k < b; k++) t += w[k]; return t; };
		var len = sections.length, best = null, bestMax = Infinity;
		for (var i = 1; i < len - 1; i++) {
			for (var j = i + 1; j < len; j++) {
				var m = Math.max(sum(0, i), sum(i, j), sum(j, len));
				if (m < bestMax) { bestMax = m; best = [i, j]; }
			}
		}
		return [sections.slice(0, best[0]), sections.slice(best[0], best[1]), sections.slice(best[1])];
	}

	function buildPaymentBar() {
		var p = state.brand.payment;
		if (!p || !p.types || !p.types.length) return null;
		var bar = el('div', 'cmb-payments');
		if (p.label) bar.appendChild(el('span', 'cmb-payments-label', p.label));
		p.types.forEach(function (t) { bar.appendChild(el('span', 'cmb-payment', t)); });
		return bar;
	}

	/* Footer of a screen with pictures: the message between two logos (twice as
	   tall), or the "We accept" line, so the two TVs share them. */
	function buildFooter(portrait) {
		var message = state.brand.footer_message;
		var foot;
		if (state.screen.footer === 'payment') {
			var pay = buildPaymentBar();
			if (!pay) return null;
			foot = el('footer', 'cmb-foot');
			foot.appendChild(pay);
			return foot;
		}
		if (!message) return null;
		foot = el('footer', 'cmb-foot is-message' + (portrait ? ' is-portrait' : ''));
		foot.appendChild(el('div', 'cmb-foot-message', message));
		if (state.brand.logo) {
			foot.insertBefore(footLogo(), foot.firstChild);
			foot.appendChild(footLogo());
		}
		return foot;
	}

	function footLogo() {
		var img = el('img', 'cmb-foot-logo');
		img.alt = '';
		img.onload = function () { fitAgain(); };
		img.src = state.brand.logo;
		return img;
	}

	/* As large as fits: on one line, or two for the message on a vertical TV. */
	function fitFooter(foot) {
		var message = foot.querySelector('.cmb-foot-message');
		for (var size = message ? 4.6 : 3.8; size > 1.4; size -= 0.1) {
			foot.style.fontSize = size + 'vmin';
			if (message ? message.scrollWidth <= message.clientWidth && message.offsetHeight <= foot.clientHeight
				: foot.firstChild.offsetWidth <= foot.clientWidth * 0.97) return;
		}
	}

	function buildHeader() {
		var logo = state.brand.logo;
		var headline = state.screen.headline;
		if (!logo && !headline) return null;
		var head = el('header', 'cmb-header');
		if (logo) {
			var img = el('img', 'cmb-logo');
			img.src = logo;
			img.alt = '';
			img.onload = function () { fitAgain(); };
			head.appendChild(img);
		}
		if (headline) head.appendChild(el('h1', 'cmb-headline', headline));
		return head;
	}

	/* Find the largest text size that fits every panel. In wide panels items
	   flow into several columns; try a few column widths and keep the best. */
	function fit(slots) {
		var html = document.documentElement;
		// Size the text as if nothing were sold out, so marking an item sold out
		// never changes the size of everything else.
		slots.classList.add('is-fitting');
		var portrait = slots.classList.contains('is-portrait');
		var widths = portrait ? [11, 13, 15, 18, 24, 999] : [999];
		// In a portrait row shared by two sections, try them side by side and stacked.
		var stacks = portrait ? [false, true] : [false];
		var splits = portrait ? [null] : columnSplits(slots);
		var best = { size: 0, width: 999, stack: false, split: null };

		stacks.forEach(function (stack) {
			slots.classList.toggle('is-stacked', stack);
			widths.forEach(function (cw) { splits.forEach(function (split) {
				applySplit(slots, split);
				slots.style.setProperty('--cmb-col-width', cw + 'rem');
				var lo = 4, hi = 400;
				while (hi - lo > 0.5) {
					var mid = (lo + hi) / 2;
					html.style.fontSize = mid + 'px';
					if (overflows(slots)) hi = mid; else lo = mid;
				}
				if (lo > best.size + 0.5) best = { size: lo, width: cw, stack: stack, split: split };
			}); });
		});
		slots.classList.toggle('is-stacked', best.stack);
		applySplit(slots, best.split);
		slots.style.setProperty('--cmb-col-width', best.width + 'rem');
		html.style.fontSize = Math.floor(best.size * 10) / 10 + 'px';
		slots.classList.remove('is-fitting');

	}

	function overflows(slots) {
		if (document.documentElement.scrollHeight > window.innerHeight + 1) return true;
		var lists = slots.querySelectorAll('.cmb-items');
		for (var i = 0; i < lists.length; i++) {
			// Too much for the box spills into an extra column off to the side.
			if (lists[i].scrollWidth > lists[i].clientWidth + 1 || lists[i].scrollHeight > lists[i].clientHeight + 1) return true;
		}
		// Names and prices stay on one line; a line that doesn't fit means "too big".
		var lines = slots.querySelectorAll('.cmb-item-line, .cmb-section-title');
		for (var k = 0; k < lines.length; k++) {
			if (lines[k].scrollWidth > lines[k].clientWidth + 1) return true;
		}
		return false;
	}

	var fitTimer = null;
	function fitAgain() {
		clearTimeout(fitTimer);
		fitTimer = setTimeout(function () {
			if (state.blackout) { renderedKey = ''; renderClosed(); return; }
			var portrait = window.innerHeight > window.innerWidth;
			var slots = root.querySelector('.cmb-slots');
			if (!slots) return;
			if (slots.classList.contains('is-portrait') !== portrait) {
				renderedKey = '';
				renderMenu();
			} else {
				var foot = root.querySelector('.cmb-foot');
				if (foot) fitFooter(foot);
				fit(slots);
			}
		}, 100);
	}
	window.addEventListener('resize', fitAgain);

	/* ---------------- media screen ---------------- */

	function renderMedia() {
		var slides = state.slides || [];
		var key = JSON.stringify([slides, state.screen.slide_seconds, state.brand]);
		prefetchMedia(slides.map(slideUrl));
		if (key === renderedKey) return;
		renderedKey = key;
		document.documentElement.style.fontSize = (Math.min(window.innerWidth, window.innerHeight) / 40) + 'px';

		if (!root.querySelector('.cmb-stage')) {
			root.innerHTML = '';
			root.appendChild(el('div', 'cmb-stage'));
		}
		if (!slides.length) {
			stopSlides();
			var stage = root.querySelector('.cmb-stage');
			stage.innerHTML = '';
			var idle = el('div', 'cmb-slide is-active cmb-idle');
			if (state.brand.logo) {
				var img = el('img', 'cmb-idle-logo');
				img.src = state.brand.logo;
				idle.appendChild(img);
			}
			stage.appendChild(idle);
			return;
		}
		if (slideIndex >= slides.length) slideIndex = -1;
		if (!slideTimer) nextSlide();
	}

	function stopSlides() {
		clearTimeout(slideTimer);
		slideTimer = null;
	}

	function nextSlide() {
		stopSlides();
		var slides = state.slides || [];
		if (!slides.length) return;
		slideIndex = (slideIndex + 1) % slides.length;
		var s = slides[slideIndex];
		var stage = root.querySelector('.cmb-stage');
		if (state.blackout || !stage) return;
		var ms = Math.max(2, state.screen.slide_seconds) * 1000;

		var slide = el('div', 'cmb-slide cmb-slide-' + s.kind);
		var src = slideUrl(s);
		var done = function () { slideTimer = setTimeout(nextSlide, 0); };

		if (s.kind === 'video') {
			var v = document.createElement('video');
			v.muted = true;
			v.playsInline = true;
			v.autoplay = true;
			v.preload = 'auto';
			v.onended = done;
			v.onerror = function () { slideTimer = setTimeout(nextSlide, 1000); };
			mediaUrl(s.url).then(function (u) { v.src = u; v.play().catch(function () {}); });
			slide.appendChild(v);
			// Skip a video that can't start (unsupported format, no network and no
			// saved copy) instead of showing a black screen.
			var started = false;
			v.onplaying = function () { started = true; };
			setTimeout(function () { if (!started && v.parentNode && slides[slideIndex] === s) nextSlide(); }, 15000);
			// Safety net in case "ended" never fires.
			slideTimer = setTimeout(nextSlide, 10 * 60 * 1000);
		} else {
			var img = el('img');
			img.src = src;
			img.alt = '';
			if (state.screen.photo_zoom) {
				// Slow zoom ("Ken Burns"): start at the photo's normal size and ease in
				// over the whole time it's on screen, including the fade out.
				img.className = 'cmb-zoom';
				img.style.transitionDuration = (ms + 1200) + 'ms';
				img.style.transformOrigin = ZOOM_ORIGINS[slideIndex % ZOOM_ORIGINS.length];
				requestAnimationFrame(function () {
					requestAnimationFrame(function () { img.classList.add('is-zooming'); });
				});
			}
			if (s.kind === 'item') {
				// Product photos are shown whole (never cropped). The photo sits in
				// the space above the name box, and its slow zoom grows it up to
				// that full size instead of past it.
				var box = el('div', 'cmb-photo');
				box.appendChild(img);
				slide.appendChild(box);
			} else {
				slide.appendChild(img);
			}
			if (s.kind === 'item' && state.screen.photo_captions !== false) {
				var showPrice = state.screen.photo_prices && s.price;
				var cap = el('div', 'cmb-caption' + (showPrice ? '' : ' no-price'));
				cap.appendChild(el('span', 'cmb-caption-name', s.name));
				if (showPrice) cap.appendChild(el('span', 'cmb-caption-price', s.price));
				slide.appendChild(cap);
			}
			slideTimer = setTimeout(nextSlide, ms);
		}

		var old = stage.querySelectorAll('.cmb-slide');
		if (old.length) {
			var fx = pickTransition();
			if (fx) slide.classList.add('fx-' + fx);
		}
		stage.appendChild(slide);
		requestAnimationFrame(function () {
			requestAnimationFrame(function () { slide.classList.add('is-active'); });
		});
		setTimeout(function () {
			for (var i = 0; i < old.length; i++) {
				var ov = old[i].querySelector('video');
				if (ov && ov.src.indexOf('blob:') === 0) URL.revokeObjectURL(ov.src);
				if (old[i].parentNode) old[i].parentNode.removeChild(old[i]);
			}
		}, 1400);
	}

	/* Transitions between photos. "random" never uses the same one twice in a row. */
	var TRANSITIONS = {
		fade: [''],
		slide: ['slide-left', 'slide-right', 'slide-up', 'slide-down'],
		zoom: ['zoom-in', 'zoom-out'],
		wipe: ['wipe-left', 'wipe-right', 'wipe-up', 'wipe-circle']
	};
	var lastFx = null;
	function pickTransition() {
		var mode = state.screen.transition || 'random';
		var list;
		if (mode === 'random') {
			list = [''].concat(TRANSITIONS.slide, TRANSITIONS.zoom, TRANSITIONS.wipe);
		} else {
			list = TRANSITIONS[mode] || [''];
		}
		var choices = list.length > 1 ? list.filter(function (f) { return f !== lastFx; }) : list;
		lastFx = choices[Math.floor(Math.random() * choices.length)];
		return lastFx;
	}

	/* Item photos can have a portrait and a landscape version. */
	function slideUrl(s) {
		var portrait = window.innerHeight > window.innerWidth;
		return portrait && s.url_portrait ? s.url_portrait : s.url;
	}

	/* Videos play straight away from the website; once a saved copy exists
	   (downloaded in the background) they play from that, so they also work
	   offline. */
	function mediaUrl(url) {
		if (!hasCaches) return Promise.resolve(url);
		return caches.open(MEDIA_CACHE)
			.then(function (c) { return c.match(url); })
			.then(function (hit) {
				if (!hit) return url;
				return hit.blob().then(function (b) { return URL.createObjectURL(b); });
			})
			.catch(function () { return url; });
	}

	/* Download every slide once so it can play with no network; drop unused files. */
	// Save these pictures for offline use (without dropping anything else).
	function cacheMedia(urls) {
		if (!hasCaches || !navigator.onLine) return;
		caches.open(MEDIA_CACHE).then(function (c) {
			urls.forEach(function (url) {
				if (!url || !/^https?:/.test(url)) return;
				c.match(url).then(function (hit) {
					if (hit) return;
					fetch(url, url.indexOf(location.origin) === 0 ? {} : { mode: 'no-cors' })
						.then(function (r) { if (r.ok || r.type === 'opaque') c.put(url, r); })
						.catch(function () {});
				});
			});
		}).catch(function () {});
	}

	function prefetchMedia(urls) {
		if (!hasCaches) return;
		var wanted = {};
		urls.forEach(function (u) { wanted[u] = true; });
		// Keep the closed picture and logo too (menu TVs on the same Pi save them).
		[state.brand.closed_image, state.brand.logo].forEach(function (u) { if (u) wanted[u] = true; });
		caches.open(MEDIA_CACHE).then(function (c) {
			Object.keys(wanted).forEach(function (url) {
				if (!/^https?:/.test(url)) return;
				c.match(url).then(function (hit) {
					if (hit) return;
					var sameOrigin = url.indexOf(location.origin) === 0;
					fetch(url, sameOrigin ? {} : { mode: 'no-cors' })
						.then(function (r) { if (r.ok || r.type === 'opaque') c.put(url, r); })
						.catch(function () {});
				});
			});
			// Two TVs on one Pi share these saved files: keep the other's too.
			var keep = otherScreensMedia();
			c.keys().then(function (keys) {
				keys.forEach(function (req) { if (!wanted[req.url] && !keep[req.url]) c.delete(req); });
			});
		});
	}

	/* Photos used by other screens whose data is saved in this browser. */
	function otherScreensMedia() {
		var keep = {};
		try {
			for (var i = 0; i < localStorage.length; i++) {
				var name = localStorage.key(i);
				if (name.indexOf('cmb-screen-') !== 0 || name === STORE_KEY) continue;
				var p = JSON.parse(localStorage.getItem(name)) || {};
				(p.slides || []).forEach(function (s) { keep[s.url] = keep[s.url_portrait] = true; });
				if (!p.screen || !p.screen.menu_photos) continue;
				(p.sections || []).forEach(function (sec) {
					sec.items.forEach(function (item) { keep[item.image_tile] = true; });
				});
			}
		} catch (e) { /* nothing readable: nothing to keep */ }
		return keep;
	}

	/* ---------------- start ---------------- */

	if ('serviceWorker' in navigator && boot.swUrl) {
		navigator.serviceWorker.register(boot.swUrl, { scope: boot.swScope }).catch(function () {});
		saveForOffline();
	}

	/* Save this page and its CSS/JS for a reboot with no network. The service
	   worker also does this, but not on the very first visit (it isn't running
	   yet) or right after a plugin update (the new worker clears old copies). */
	function saveForOffline() {
		if (!hasCaches || !navigator.onLine) return;
		var files = [];
		var link = document.querySelector('link[rel="stylesheet"][href*="display.css"]');
		var script = document.querySelector('script[src*="display.js"]');
		if (link) files.push(link.href);
		if (script) files.push(script.src);
		caches.open('cmb-shell-' + state.asset_version).then(function (c) {
			files.forEach(function (f) {
				c.match(f).then(function (hit) { if (!hit) c.add(f).catch(function () {}); });
			});
		}).catch(function () {});
		var page = location.origin + location.pathname;
		caches.open('cmb-pages').then(function (c) {
			return c.match(page).then(function (hit) {
				if (hit) return;
				return fetch(page, { cache: 'no-store' }).then(function (r) { if (r.ok) return c.put(page, r); });
			});
		}).catch(function () {});
	}
	store(state);
	render();
	setTimeout(poll, boot.pollMs);

	// Belt and braces for a screen that runs for days: reload once a night at
	// 4am when online, to clear any memory build-up in the browser.
	setInterval(function () {
		var d = new Date();
		if (d.getHours() === 4 && d.getMinutes() === 0 && Date.now() - lastOk < 60000) location.reload();
	}, 60000);
})();
