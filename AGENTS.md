# AGENTS.md

This file provides guidance to AI coding agents working in this repository.

## What this is

A disposable DDEV site for testing the `views_geojson` Drupal module. It runs Drupal 10.6 and PHP 8.3, with Geofield, Geolocation, Leaflet and Drush. It isn't a real project, so nothing here needs preserving except the setup itself.

Module development happens in a separate repo, usually `~/dev/views_geojson`. `web/modules/contrib/views_geojson` here is a Composer-managed git clone that holds whichever code is under test.

The site is normally stopped. Start it with `ddev start`, and stop it again when finished.

## Mutagen

This site uses DDEV's Mutagen file sync, which sets the rules for working here:

- Don't bind-mount or symlink the module into the site. Sync could carry those files into the site's own clone. Copy the code in instead.
- Run `ddev mutagen sync` after editing files on the host, or the container may run stale code.
- Confirm that `ddev` commands really succeeded. A flush error and stopped containers have occurred right after a snapshot, and `drush` commands failed while later ones appeared to work. Check `ddev describe` before trusting results.

## Testing a module branch

`scripts/run.sh` compares the module's output between two versions in one step:

```sh
web/modules/custom/views_geojson_testbed/scripts/run.sh 8.x-1.x my-branch
web/modules/custom/views_geojson_testbed/scripts/run.sh 0ab4cfc WORKTREE
```

- **Refs:** each argument is a commit, branch or tag in `~/dev/views_geojson`, or `WORKTREE` for its working tree, including uncommitted and untracked files except `AGENTS.md`, `CLAUDE.md` and `docs/`. Set `VGJ_REPO` to use another repo.
- **Stale branches:** the script warns when a local branch differs from its upstream, but only as of the last fetch. Run `git fetch` in the module repo first, or pass a commit hash.
- **What it does:** it starts DDEV if needed and checks that the module clone is clean and the testbed module is disabled. Then it snapshots the database as `vgj-run`, enables the testbed module, runs `setup.php`, installs each version into the clone, runs `updb`, captures output, and runs `compare.py`. Versions are installed with `git archive`, so the clone's own git state isn't changed.
- **Cleanup:** afterwards it always restores the snapshot and deletes it, restores the clone, rebuilds caches, and checks `config:status`, even when a step fails or the run is interrupted. It stops DDEV only if it started it. It exits non-zero if any of this fails, and says what to fix.
- **Report:** the comparison is printed and saved to `out/compare.txt`, headed by the two commits that were compared.

If a run dies before cleanup, for example because the machine slept, the next run refuses to start while the `vgj-run` snapshot exists. Restore it with `ddev snapshot restore vgj-run` if the database needs it, delete it with `ddev snapshot --cleanup --name vgj-run -y`, and check `git -C web/modules/contrib/views_geojson status`.

`capture.sh` and `compare.py` can still be run by hand for one-off checks. Capture the baseline before changing the module's code, or the comparison means nothing.

## Linting a module version

`scripts/lint.sh` runs PHPCS, PHPStan and CSpell on a version of the module the way the module's GitLab CI does, so problems show up before a push:

```sh
web/modules/custom/views_geojson_testbed/scripts/lint.sh            # working tree
web/modules/custom/views_geojson_testbed/scripts/lint.sh my-branch
```

- **How:** it takes one ref, defaulting to `WORKTREE`, and installs that version into the module clone, because PHPStan needs the module inside the Drupal codebase. It restores the clone afterwards and doesn't touch the database. It exits non-zero if any tool finds problems, and saves the report to `out/lint.txt`.
- **Config:** like CI, it uses the module's own `phpcs.xml`, `phpstan.neon` or `.cspell.json` if there is one. Otherwise it uses the GitLab templates' defaults, copied into `scripts/lint/`. Those run the `Drupal` PHPCS standard without `DrupalPractice`, and PHPStan at level 0. If the templates change their defaults, update the copies.
- **Tool versions:** the dev dependencies match the major versions CI gets from the latest stable Drupal's `drupal/core-dev`: `drupal/coder` 8.3, PHPStan 2 and `phpstan-drupal` 2, which brings the deprecation rules. Don't upgrade Coder to 9 until CI does, because other versions can flag things CI doesn't.
- **CSpell:** CI runs the cspell that current core ships, with current core's dictionaries, after the templates' `prepare-cspell.php` adds dictionaries, ignored paths and the module's name. `scripts/lint/` holds copies of all of these: cspell 9.8 in `package.json`, installed into `node_modules/` on first run, and the dictionaries from core 11.4.x in `cspell/core/misc/cspell/`. They don't depend on the testbed's core version, so a core update doesn't change them. Refresh them when CI moves to a new core minor. Project-specific words go in the module's `.cspell-project-words.txt`, as in CI.
- **Differences from CI:** CI analyses against the latest Drupal 11, and the testbed runs 10.6, so deprecation results can differ. Drupal 11.1+ hook attributes such as `#[Hook]` don't exist in Drupal 10, so `lint.sh` wraps the PHPStan config in `out/phpstan-lint.neon` to ignore exactly that error. PHP ignores missing attribute classes at runtime. `drupal/core-dev` isn't installed: the lint packages are required directly, pinned to CI's major versions.

`scripts/lib.sh` holds what `run.sh` and `lint.sh` share: paths, resolving refs, and installing a version into the clone and restoring it.

## The testbed module

`views_geojson_testbed` stays disabled except during a test run. The snapshot restore disables it again.

- `scripts/harness.php` renders every GeoJSON display of every view whose ID starts with `geojson`, then runs extra scenarios against `geojson:geojson_export_1`, including alter hooks and inaccessible fields. It changes views in memory only. Scenarios for option-specific behavior only run if the module code defines those options.
- Some scenarios check claims from the issue drafts in the module repo's `docs/`: `missing_field:*` removes each data source's field, `counter_as_name` and `counter_in_rewrite` use the lat/lon view's Counter field, and `wkt_no_entity` builds an unsaved view of the dblog `watchdog` table, whose rows have no entity. They record current behavior, including fatal errors, so a fix shows up as a difference.
- For each scenario the harness records PHP warnings and anything written to dblog, such as the module's "Invalid WKT" error. Line numbers are left out so unrelated edits don't show up as differences.
- `scripts/capture.sh` requests each display's path over HTTP. Add new paths to its list. Non-JSON responses, such as 404 pages, are reduced to their status and content type because their HTML changes between requests.
- `RowIndexProbe` is a Views field that reports `view->row_index`. Use it to check row state, because core's Counter field doesn't work with this module. Counter renders a placeholder, `{{ counter }}`, which core replaces in `postRender()`. The GeoJSON style never calls `postRender()`, so the placeholder is output as is.
- Output goes to `out/`, which is ignored by git.

## Test views

Each data source has a plain display and a bbox display. The bbox displays filter on a fixed Colorado bounding box, and `setup.php` creates content inside and outside it.

| View | Display | Path | Tests |
|---|---|---|---|
| `geojson` | `geojson_export_1`, `rest_export_1` | `geojson/geofields.geojson`, `rest/geofields.geojson` | geofield |
| `geojson` | `geojson_export_2` | `geojson/geofields-bbox-colorado.geojson` | geofield bbox, point logic |
| `geojson` | `geojson_export_3` | `geojson/multi-geofields.geojson` | multivalue geofield |
| `geojson` | `geojson_export_4` | `geojson/geofields-bbox-colorado-full.geojson` | geofield bbox, full geometry (`generalQuery()`) |
| `geojson` | `geojson_export_5` | `geojson/geofields-bbox-query.geojson` | `BBoxQuery`, bbox from `?bbox=` |
| `geojson_lat_lons` | `geojson_export_1`, `rest_export_1` | `geojson/latlons.geojson`, `rest/latlons.geojson` | lat/lon, and a Counter field on every lat/lon display |
| `geojson_lat_lons` | `geojson_export_2` | `geojson/latlons-bbox-colorado.geojson` | lat/lon bbox |
| `geojson_wkt` | `geojson_export_1` | `geojson/wkt.geojson` | WKT, from a multivalue string field |
| `geojson_wkt` | `geojson_export_2` | `geojson/wkt-bbox-colorado.geojson` | WKT bbox, which the module doesn't filter |
| `geojson_geolocation` | `geojson_export_1` | `geojson/geolocation.geojson` | geolocation |
| `geojson_geolocation` | `geojson_export_2` | `geojson/geolocation-bbox-colorado.geojson` | geolocation bbox |

- **Content:** the database has only two nodes, so `setup.php` adds the rest. That includes a polygon that crosses Colorado's border with its centroid outside it, so point logic excludes it and full-geometry logic includes it. It also includes a WKT linestring, which the module drops (#3332457), and an invalid WKT value.
- **Bbox in the harness:** `BBoxArgument` caches the parsed bbox in a `static`, so in the harness's single process every bbox display filters on the first bbox parsed. They all use the same Colorado bbox, so this only affects `geojson_export_5`. HTTP requests are separate processes and aren't affected.
- **Known module behavior the captures record:** The lat/lon view's Counter field outputs `{{ counter }}` instead of 1, 2. `geojson_export_5` without `?bbox=` returns a 404 and renders nothing in the harness, although `BBoxQuery` says all values are shown. The WKT linestring is dropped and logged as "Invalid WKT ... : Array", with a PHP "Array to string conversion" warning. The invalid WKT value is dropped without being logged.

## Planned work

Neither of these has been started. Both were planned in December 2026.

### A Drupal 11 testbed

The goal is to run `run.sh` and `lint.sh` against Drupal 11 as well as 10. That would test the Drupal 11.1+ `#[Hook]` path, which this site can't. It would also match CI's PHPStan deprecation results and prepare for Drupal 12 work.

- **Layout:** a second checkout of this repo, such as `~/www/geojson-d11`, on a long-lived `d11` branch. The branch needs its own DDEV project name in `.ddev/config.yaml`, plus its own `composer.json`, `composer.lock` and `config/sync`. The scripts find the site from their own location, so they work unchanged in a second checkout.
- **Keeping it in sync:** change scripts and the testbed module on `main`, and merge `main` into `d11` regularly. Expect conflicts only in the Composer files and config.
- **Database:** start from this site's database, exported with `ddev export-db` and imported into the new project. Then upgrade it with `updb`, so the content and test views match.
- **Upgrade:** require `drupal/core-recommended`, `drupal/core-composer-scaffold` and `drupal/core-project-message` at `^11.4`, and `drush/drush` at `^13`. PHP 8.3 already meets Drupal 11's requirement. As of December 2026, the installed Geofield, Geolocation, Leaflet, Address, Geocoder, Devel and jQuery UI releases declare Drupal 11 support. Gin 4.1 and Gin Toolbar 2.1 only allow `<11.2`, so update them or drop them, since nothing here needs the admin theme. The module clone's commit declares `^11`.
- **After upgrading:** export config, run `run.sh 8.x-1.x 8.x-1.x` to check the captures are deterministic, and compare them with this site's captures to see what Drupal 11 changes. Run `lint.sh`. Its ignore for missing hook attribute classes then matches nothing, which is harmless.
- **Later:** a `d12` branch, once Drupal 12 and the contrib modules allow it.

### Kernel tests in the module

The goal is to move the harness's checks into the module as Kernel tests, so GitLab CI runs them on every MR, for everyone. This changes the module, so it needs its own drupal.org issue.

- **Where:** `tests/src/Kernel/` in the module, with a test module in `tests/modules/views_geojson_test/`. The test module holds the content types, fields and views in `config/install`, trimmed from this site's `config/sync`.
- **Dependencies:** add `drupal/geofield` and `drupal/geolocation` to the module's `require-dev`, so CI installs them. Lat/lon and WKT need only core fields.
- **Tests:** extend `ViewsKernelTestBase`. Create content in `setUp()` the way `setup.php` does, then render each display and assert on the decoded GeoJSON: feature names, geometry types and properties.
- **First tests:** cover behavior that's correct today, so the tests pass when they land. That means each data source's plain display, point and full-geometry bbox modes, `hook_geojson_view_alter`, inaccessible fields, and the name and description options.
- **Known bugs:** the bugs in the module repo's `docs/` drafts get their tests in the MR that fixes them, not before.
- **CI:** the templates run PHPUnit automatically once tests exist. Consider opting in to the previous-major variants, so Drupal 10 is tested as well as 11.
- **The testbed's role afterwards:** this site stays useful for comparing two versions' output, checking real HTTP responses and exploring. Kernel tests become the regression guard.

## Keep out of commits

- Don't commit database dumps.
- Don't run `drush config:export` during a test run, because it would capture temporary changes in `config/sync`. To change the test views or content types, make the change on the base database, outside a run, and export it.
