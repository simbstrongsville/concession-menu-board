/* Concession Menu Board service worker (served at /menu-board/sw.js).
 *
 * Lets a TV reboot and still show the board with no network:
 * - Screen pages: network first, cached copy if the network is down.
 * - Plugin CSS/JS: cached copy first (they're versioned).
 * - Photos/videos: from the "cmb-media" cache the page fills.
 * - Data API: always network; the page itself falls back to its saved copy.
 */
var VERSION = '__CMB_VERSION__';
var SHELL = 'cmb-shell-' + VERSION;
var PAGES = 'cmb-pages';

self.addEventListener('install', function () {
	self.skipWaiting();
});

self.addEventListener('activate', function (event) {
	event.waitUntil(
		caches.keys().then(function (keys) {
			return Promise.all(keys.map(function (k) {
				if (k.indexOf('cmb-shell-') === 0 && k !== SHELL) return caches.delete(k);
			}));
		}).then(function () { return self.clients.claim(); })
	);
});

/* Shown only when there is no network AND no saved page. It keeps retrying,
   so the TV fixes itself as soon as the website answers (older versions
   showed a plain black page here that only a manual reload cleared). */
var RETRY_PAGE = '<!doctype html><html><head><meta charset="utf-8"><title>Menu board</title>' +
	'<style>html,body{margin:0;height:100%;background:#10261a;color:#fff;cursor:none}' +
	'body{display:flex;align-items:center;justify-content:center;font:600 3vmin sans-serif;opacity:.6}</style></head>' +
	'<body>Connecting to the menu\u2026<script>setTimeout(function(){location.reload()},5000)<\/script></body></html>';

function screenPage(req, url) {
	var key = url.origin + url.pathname;
	var net = fetch(req).then(function (res) {
		if (res.ok) {
			var copy = res.clone();
			caches.open(PAGES).then(function (c) { return c.put(key, copy); });
		}
		return res;
	});
	var saved = caches.open(PAGES).then(function (c) { return c.match(key); }).then(function (hit) {
		// Copies saved by versions before 0.5.2 live in the versioned cache.
		return hit || caches.match(key);
	});
	return timeout(6000, net).catch(function () {
		return saved.then(function (hit) {
			if (hit) return hit;
			// Nothing saved: a slow website is better than a black screen, so
			// keep waiting for the real page as long as it takes.
			return net.catch(function () {
				return new Response(RETRY_PAGE, { headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
			});
		});
	});
}

function timeout(ms, promise) {
	return new Promise(function (resolve, reject) {
		var t = setTimeout(function () { reject(new Error('timeout')); }, ms);
		promise.then(function (v) { clearTimeout(t); resolve(v); }, function (e) { clearTimeout(t); reject(e); });
	});
}

self.addEventListener('fetch', function (event) {
	var req = event.request;
	if (req.method !== 'GET') return;
	var url = new URL(req.url);

	// Live data: never cache here.
	if (url.pathname.indexOf('/cmb/v1/') !== -1 || url.searchParams.get('rest_route')) return;

	// The screen page itself. Saved in its own cache (not the versioned one) so
	// a plugin update never leaves a TV with no saved page.
	if (req.mode === 'navigate') {
		event.respondWith(screenPage(req, url));
		return;
	}

	// Plugin display assets.
	if (url.pathname.indexOf('/concession-menu-board/assets/') !== -1) {
		event.respondWith(
			caches.open(SHELL).then(function (c) {
				return c.match(req).then(function (hit) {
					return hit || fetch(req).then(function (res) {
						if (res.ok) c.put(req, res.clone());
						return res;
					}).catch(function (e) {
						// Offline and not in this version's cache: any saved copy will do.
						return caches.match(req, { ignoreSearch: true }).then(function (any) {
							if (any) return any;
							throw e;
						});
					});
				});
			})
		);
		return;
	}

	// Photos and videos the page has saved.
	if (req.destination === 'image' || req.destination === 'video') {
		event.respondWith(
			caches.open('cmb-media').then(function (c) {
				return c.match(req.url).then(function (hit) {
					return hit || fetch(req);
				});
			})
		);
	}
});
