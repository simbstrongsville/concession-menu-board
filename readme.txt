=== Concession Menu Board ===
Version: 0.11.2 (updates from GitHub through the normal WordPress Plugins screen)

== Install ==
1. WordPress admin > Plugins > Add New > Upload Plugin, choose concession-menu-board.zip, Activate.
2. Menu Board > Settings: paste a Square access token (read-only is enough:
   ITEMS_READ and MERCHANT_PROFILE_READ). Better: put it in wp-config.php instead:
       define( 'CMB_SQUARE_ACCESS_TOKEN', 'EAAA...' );
3. Save once, then tick the stand's Square locations and the categories that
   should start on the board (Food, Drinks, Candy...). Save again.
4. Click "Sync from Square now".

== How sync works ==
- One board line per Square item variation. Only items sold at the chosen
  locations come in. Names starting with "Vol -" (editable list) are ignored.
- Items in the chosen categories start on the board; others come in hidden.
- Square owns name and price until someone edits them here. Edited fields are
  kept on future syncs ("Go back to the Square price" undoes it).
- Sold out, hidden, order and section are local only. Nothing is written to Square.
- Items deleted in Square are flagged "Removed from Square" and leave the board.
- Runs hourly (can be turned off) and on demand.

== Who can do what ==
- Menu Editor role (new): edit menu items only. Can't see posts, pages or settings.
- Editors: same as Menu Editor plus their usual rights.
- Administrators: everything, including Square settings and sync.

== API (for the screens and the phone page) ==
GET  /wp-json/cmb/v1/version   public, tiny; screens poll this
GET  /wp-json/cmb/v1/menu      public; full board
GET/POST /wp-json/cmb/v1/items, PATCH/DELETE /wp-json/cmb/v1/items/{id},
POST /wp-json/cmb/v1/sold-out/reset   (Menu Editor or above)
POST /wp-json/cmb/v1/sync              (Administrator)

== Screens (new in 0.2.0) ==
Menu Board > Screens > Add Screen. One screen per TV. Pick:
- Type: "Menu and prices" or "Photos and videos".
- Sections: which menu sections to show (none = all).
- Sold-out items: crossed out with a SOLD OUT label, or hidden.
- Photos and videos (media screens): pick from the Media Library, plus
  optional item photos with name and price.
After publishing, the screen shows its TV address, e.g.
  https://your-site/menu-board/football-menu/
Open that once on the Raspberry Pi. Every change made in WordPress shows on
the TV within about 5 seconds, with no page reload.

Text sizes itself to fill the screen in portrait or landscape at any
resolution. Logo and colors: Menu Board > Settings > Look of the screens.

Failsafe: each TV keeps its last menu, the page itself and all photos/videos
saved in Chrome. If the network drops, the screen keeps running; it even
survives a reboot with no network (needs https, and Chrome must not run in
incognito/guest mode). A small orange dot in the bottom-right corner means the
TV has been offline for more than 15 seconds. It catches up on its own.
If you use a caching plugin, exclude /menu-board/ and /wp-json/cmb/ from caching.

== Phone page (new in 0.3.0) ==
https://your-site/menu-board/  (also under Menu Board > Phone control)
Volunteers log in and see every item with an on/off switch (show it on the
screens or not) and a big Available / SOLD OUT button.
Tap a name to change its price, name, section or description, or take it off
the board. "Clear sold out"
resets everything at the start of a game. Several phones can be used at once;
each one refreshes itself within about 5 seconds.
Tip: on the phone, use "Add to Home Screen" so it opens like an app.

Giving volunteers access: Users > Add New, Role = Menu Editor. They land on the
phone page after logging in and can't reach anything else on the site. One
shared "concessions" login also works.

== Renaming items for the screens ==
Menu Board > Menu Items: click a name (or hover > Quick Edit) and change the
title. The screens use the new name, and Square syncs keep it. The list shows
the original "Square name" under Source for renamed items. To go back, open the
item and tick "Go back to the Square name". Nothing is changed in Square.

== Merging sections ==
Menu Board > Menu Sections > click a section > "Merge into" > pick the target >
Update. Its items move over, the section disappears from the screens, and new
Square items from that Square category land in the target from then on.

== Photo motion ==
Photo screens slowly zoom in on each photo (about 12% over the time it is
shown, each toward a slightly different spot). Videos are not zoomed. Turn it
off per screen: Menu Board > Screens > edit > Motion.

== Payment types bar ==
Menu Board > Settings > Look of the screens > Payment types: a label (default
"We accept") and one payment type per line. Shown along the bottom of every
menu screen; leave empty for no bar.

== Reordering items ==
Phone page > Reorder (bottom bar). Drag the ≡ handle to move an item within its
section, then tap Done. The screens follow the new order within seconds, and
Square syncs never change it.

== Screen photos ==
Each item can have a large landscape photo (horizontal TVs) and a portrait
photo (vertical TVs), used instead of the small Square photo. Each TV uses the
one matching its shape, else the other, else Square's. Phone page: tap an
item > Add photo under each. wp-admin: edit the item > "Landscape screen photo"
and "Portrait screen photo" boxes. The TVs get the full-size originals.
Photo screens: Menu Board > Screens has three switches: "Item photos" (mix
menu item photos in with your photos and videos), "Name" (the green name box
on item photos) and "Show price with name". Product photos are always shown whole
(never cropped), floating on a white background, with the name box below the photo.
Their slow zoom grows from 90% up to full size. A portrait photo fills a
vertical TV best.

== Sales tally (new in 0.5.1) ==
https://your-site/menu-board/sales/ (also Menu Board > Sales tally in wp-admin,
and the ☰ menu on the phone page). One screen for a phone, tablet or computer:
number of sales, items sold, cash, credit card (before tips), tips, any
other tender (gift card etc.), refunds, and the grand total, plus how many of
each product sold. Opens on today and updates every 15 seconds; pick another
day with the date box or the arrows, and "Today" goes back to live.
It covers the board's Square locations (settings) only; there is no location
box (0.7.0). Days follow the location's time zone.
Administrators can always see it. Tick "Menu Editors (volunteers) can see
sales too" in Settings to let volunteers in. Reads Square's Orders API only
(ORDERS_READ); nothing is written to Square. Results are cached 15 seconds so
many viewers don't multiply calls to Square.
Everyone has to log in to see it (the no-login link was removed in 0.12.0).

== Pi start-up fix (0.5.2) ==
A TV that came up black after menu-start.html opened the screen (and only
showed the menu after a manual reload) is fixed:
- If the website is slow to answer at boot and there's no saved copy, the
  screen now keeps waiting for it instead of showing a black page.
- If there's truly no network and no saved copy, it shows "Connecting to the
  menu..." and retries every 5 seconds on its own.
- The saved offline copy of the page no longer gets wiped by a plugin update.

== Updates (new in 0.6.0) ==
The plugin now updates like any other: Dashboard > Updates or the Plugins
screen shows "There is a new version" with "Update now", and the
"Enable auto-updates" link works too. Versions come from GitHub releases at
https://github.com/simbstrongsville/concession-menu-board/releases
- WordPress checks about twice a day. To check right away, click
  "Check for updates" under the plugin's name on the Plugins screen.
- Updating keeps all items, screens and settings (they live in the database).
- If the repo is ever made private, add a read-only GitHub token to
  wp-config.php:  define( 'CMB_GITHUB_TOKEN', 'github_pat_...' );
  A warning on the plugin's row means GitHub could not be reached.
- 0.6.1: follows the repo's new name, simbstrongsville/concession-menu-board.

== Sales tally: concessions only + timeline (0.7.0) ==
- The location pulldown is gone. The tally always covers the Square
  location(s) ticked for the board in Settings (every active location if
  none are ticked).
- New "Sales through the day" graph at the bottom: pick a product (or All
  products) and see how many sold in each 5-minute slot, in the stand's
  time zone. Hover or tap a bar for its count. It updates live with the rest
  of the page and remembers the product you picked.

== One ⋯ menu on the phone page and the sales tally (0.8.0) ==
- Both pages have the same ⋯ button at the top right. It opens the same
  short menu: who is signed in, "Menu board", "Sales tally" (the page you're
  on is ticked) and "Log out". Tap outside it or press Esc to close it.
- Menu Editors who can't see sales only get "Menu board" and "Log out".
  The no-login sales link has no menu.
- Removed from the phone page: the "+ Add item" button, and the old menu's
  screen links, screen edit links, "Sync prices from Square", "Open
  WordPress admin" and "Close". Sync and screens are still in wp-admin
  under Menu Board.
- The sales tally footer no longer has its own "Phone control" and "Log
  out" links; they're in the ⋯ menu.

== Turn screens black button (0.9.0) ==
- New black button at the bottom of the phone page: "Turn screens black".
  It asks "Are you sure?" and then every TV (menu and photo screens) goes
  plain black within a few seconds. Handy for the anthem, a ceremony, or
  when the stand is closed.
- While the TVs are black, the phone page says so at the top and the button
  turns green: "Turn screens back on". Tap it and the menu and photos come
  back within a few seconds.
- It stays black until someone turns it back on, even if a TV restarts.

== "Sorry we're closed" screens (0.10.0) ==
- The black button is now a red "Show "Closed" on the screens" button.
  Instead of going black, menu TVs show "SORRY WE'RE CLOSED" in huge white
  letters filling a red screen, and photo TVs show the logo (from Menu Board
  > Settings) as big as it fits on a black background. A photo TV with no
  logo set shows the closed sign too.
- While they're showing that, the phone page says so at the top and the
  green button at the bottom reads "Show the menu again".

== "Closed" picture on the menu TVs (0.11.0) ==
- When the phone's "Show "Closed" on the screens" button is on, menu TVs
  now show a "Concessions - Sorry we're closed" picture on black, as big as
  it fits. Photo TVs still show the logo on black.
- To use a different picture, go to Menu Board > Settings > "Closed"
  picture and click "Choose picture". "Use the built-in sign" goes back to
  the standard one. A wide PNG with a transparent background looks best.
- The picture is saved on each TV, so it shows even if the internet drops.

== Volunteer check-in link (0.11.1) ==
- If the Volunteer Signup plugin is installed, the ⋯ menu on the phone page
  and the sales tally has a "Volunteer check-in" link for anyone who can
  check volunteers in.

== Closed screens fix (0.11.2) ==
- Fixed: the TVs could go plain black instead of showing the "Closed"
  picture or the logo, when those pictures come from a different web
  address than the site (for example a CDN or image-speedup plugin).
- If a picture still can't load, the TV now shows a red "SORRY WE'RE
  CLOSED" sign instead of a black screen.

== ☰ menu, Concessions Lead logins (0.12.0) ==
- The ⋯ menu is now a ☰ button at the top left, on the menu board, sales
  tally, volunteer check-in and inventory pages. "Inventory" is in the menu
  for people who can open it. Update Volunteer Sign Up (0.10.0) and Concession
  Inventory (0.4.0) too, so the menu shows on their pages.
- New role for the concessions head and assistant: Concessions Lead. It opens
  those four pages without giving access to the rest of the website. Go to
  Users > Add New (or edit a user) and set Role to "Concessions Lead". They
  land on the menu board after logging in.
- All four pages need a login. The sales tally's no-login link is gone; an old
  link now asks for a login. The TVs still show the menu without one.

== Item pictures on the menu screens (0.13.0) ==

A menu screen can now show pictures of its items next to the list. Go to Menu Board > Screens, open a screen and choose under "Pictures":

* No pictures: the list only, as before. Every screen starts this way.
* Conveyor belt: pictures with names and prices glide along the bottom of the screen. Good for food and drinks.
* Picture wall: the list with a picture of every item beside it. The pictures take turns stepping forward while their line on the list lights up. Good for candy.

Tick the sections you want on each screen, for example Food and Drinks on one and Candy on the other. Sold-out items drop out of the pictures and come back when you mark them available. Items with no photo are only on the list. It works on horizontal and vertical TVs and without internet.

== Conveyor belt shows only pictures (0.13.1) ==

The conveyor belt no longer shows names and prices under the pictures. They are on the list above it.

== Footer on the picture screens (0.13.2) ==

Screens with the conveyor belt or picture wall no longer have a logo and headline at the top, so the list and pictures are bigger. Each has one line along the bottom instead: "Proceeds go to Strongsville Music Boosters" with the conveyor belt, and "We accept" with the payment types with the picture wall. To swap them, open the screen under Menu Board > Screens and choose under "Footer". Change the wording under Menu Board > Settings.

== Picture wall stands still (0.13.3) ==

The names and pictures on the picture wall no longer light up one after the other.

== New footer message (0.13.4) ==

The footer on the conveyor belt screen is twice as tall, has the logo at both ends and reads "Sales benefit the Strongsville Instrumental Music Boosters • Thank you!". Change the wording under Menu Board > Settings, "Footer message".
