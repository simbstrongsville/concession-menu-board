# Concession Menu Board

WordPress plugin for live concession stand menu boards: items and prices from
Square, sold-out switches from a phone, and TV screens (Raspberry Pi + Chrome)
that update within seconds without a reload. See [readme.txt](readme.txt) for
setup and features, and [pi/](pi/) for the Raspberry Pi start-up scripts.

## Install

Download `concession-menu-board.zip` from the
[latest release](../../releases/latest) and upload it under
Plugins > Add New > Upload Plugin. After that, WordPress offers new versions
on its own Updates screen.

## Releasing a new version

1. Bump the version in **both** places in `concession-menu-board.php`:
   the `Version:` header and `CMB_VERSION`. Add a line to `readme.txt`.
2. Commit and push to `main`.

That's it. The Release workflow sees the new version, checks both places
match, creates the tag (e.g. `v0.6.1`), builds
`concession-menu-board.zip` and publishes a GitHub release. Sites pick it up
on their next update check (or right away via "Check for updates" on the
Plugins screen).

Build the zip locally with `bin/build-zip.sh` (output in `dist/`).

## Working on the code

Start with [CLAUDE.md](CLAUDE.md): architecture, design decisions, release
flow, Pi setup and how to test. Test scripts are in [dev-tests/](dev-tests/).

## License

GPL-2.0-or-later
