# Contributing to PressBridge

Thanks for helping. Contributions of all sizes are welcome: bug reports, docs, tests and features.

## Ground rules
- Be kind; see the [Code of Conduct](CODE_OF_CONDUCT.md).
- **Never paste WordPress, WooCommerce or ACF source code** (GPL) into this MIT project. Describe the behaviour and write a test instead. See `docs/adr/0003-clean-room.md`.
- Security issues: see [SECURITY.md](SECURITY.md). Don't open a public issue.

## Workflow
1. Open an issue first for anything bigger than a small fix.
2. Fork, then branch from `develop` (features and fixes for Laravel 9–13) or from `1.x`, once it exists (legacy fixes only). Open pull requests against `develop`. `main` only receives release merges.
3. Write a failing test, make it pass, and keep the code PHP 8.0-compatible on `develop` and PHP 5.5-compatible on `1.x`. Tests must run on PHPUnit 9.6–12: name methods `test_*`, keep data providers `public static`, and write each piece of metadata both as a doc comment and as an attribute (e.g. `@dataProvider cases` plus `#[DataProvider('cases')]`). The two must match one for one, because PHPUnit 10+ ignores the doc comment once any attribute is present. See `docs/adr/0005-testing-and-quality.md`.
4. Run `composer test`, `composer analyse` and `composer format`.
5. Use [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`...), and add a line to `CHANGELOG.md` under *Unreleased*.
6. Open a PR using the template.

## Running the test matrix locally
CI tests every supported PHP / Laravel / database combination. You can run the same cells on your machine with Docker; no extra PHP versions are needed on the host.

Requirements: Docker with Compose v2 (`docker compose`), and `composer install` run once on the host.

```bash
composer matrix smoke                   # four boundary cells (oldest and newest), a quick check
composer matrix full                    # every cell in tests/docker/matrix.json, as CI runs on every push (slow)
composer matrix cell 8.0 9 mysql:5.7    # one cell: <php> <laravel> <db>
composer matrix down                    # stop and remove the database containers and their data
```

- The cell lists live in `tests/docker/matrix.json`, shared with CI. Databases: `mysql:8.4`, `mysql:5.7`, `mariadb:11`, `mariadb:10.11`.
- Each cell runs in a `pressbridge-php:<php>` image (built on first use) against a copy of the repository, so your local `vendor/` is never touched.
- The databases run as the Compose project `pressbridge` (`tests/docker/compose.yml`), user `root`, password `root`, database `pressbridge`. Host ports: MySQL 8.4 on 13306, MySQL 5.7 on 13307, MariaDB 11 on 13308, MariaDB 10.11 on 13309.
- A table of PASS/FAIL results is printed at the end; the command exits non-zero if any cell fails.

### Performance and compatibility testing

Two opt-in suites stay out of `composer test`.

**Benchmarks** hold the common read paths to fixed budgets, counted on a real fixture database:

| Check | Budget |
|---|---|
| 100 posts with `with('meta')` | at most 3 queries |
| A menu tree | at most 4 queries cold, 2 warm |
| WooCommerce orders with `withDetails()` | the same number of queries for one order as for all of them (HPOS and posts storage) |
| Password checks through PressBridge | fails only when the median of 15 runs is over the plain PHP primitive by more than 25% and more than 2 ms |

```bash
PRESSBRIDGE_BENCHMARKS=1 PRESSBRIDGE_REQUIRE_DB=1 composer benchmarks
```

**Round-trip:** WordPress itself reads back the data PressBridge writes, on 4.4, 5.9, 6.8 and 7.1. PressBridge writes posts (with dates in a non-UTC site time zone), meta, a featured image, terms and their counts, a comment with meta, a password and an option; then WP-CLI, running real WordPress in its own Docker container, reads each one back and must see the same values, and must accept the password.

```bash
composer roundtrip 7.1                     # needs Docker; starts the database and the WP-CLI container
composer roundtrip 7.1 -- --db=mysql:8.4   # another local database service
```

Benchmarks run on one CI cell; the round-trip runs as its own job (4.4, 5.9, 6.8, 7.1) on every push to `develop` and on manual runs.

## WordPress fixtures
Integration tests run against real WordPress databases, not hand-written SQL. Each fixture in `tests/fixtures/wp/<label>/` is produced by installing that WordPress version in Docker, seeding a fixed dataset with WP-CLI, and dumping the database.

```bash
composer fixtures:build -- 7.1               # rebuild one version (writes dump.sql + manifest.json)
composer fixtures:build -- 7.1 --prefix=xyz_ # same, with a custom table prefix (label 7.1-xyz)
composer fixtures:build -- multisite         # rebuild one profile (see below); any label from profiles.json works
composer fixtures:build-all                  # rebuild every version, then every profile
```

- The versions, and the PHP / WP-CLI / database used to build each, are listed in `tests/fixtures/build/versions.json`.
- The seed, manifest and clean-up scripts in `tests/fixtures/build/` are our own code; WordPress itself is downloaded inside a throwaway container and never copied into the repository. Its default sample content is removed before seeding.
- **Profiles** (`tests/fixtures/build/profiles.json`) are named builds on top of a WordPress branch: same WordPress, PHP and WP-CLI as the branch (and its database unless the profile sets `db`), plus optional `plugins` (wordpress.org slug and exact version, installed and activated inside the build container only), `multisite` (a subdirectory network, converted with `wp core multisite-convert`), `options` and `seed` scripts in `tests/fixtures/build/profiles/`. A profile script runs after the common seed and is called with a mode: `seed`, `manifest <file>` (adds its own top-level manifest key, such as `multisite`) and `normalise`. Profiles write no hash vectors. A profile script may also write files below `/tmp/pb-export/` in the container; the build copies them to the same path below `tests/fixtures/` (for example `tests/fixtures/acf/json/`), replacing the files of those folders.
- Plugins are downloaded from wordpress.org inside the throwaway build container, at the exact version pinned in `profiles.json`, and are never committed. The build is offline apart from those downloads: other outgoing HTTP, and WordPress's update and version checks, are refused and listed in the build output. Texts a plugin writes by default (pages, policy texts, e-mail footers, gateway descriptions) are deleted or replaced with short placeholders, so the dumps hold only our own text.
- The `multisite` profile has two sites (`/` and `/site2/`, tables `wp_` and `wp_2_`), the installer's `admin` as super admin, and network users `spammer1` (spam) and `deleted1` (deleted). WordPress's default texts for new sites and e-mails in the network options (`first_post`, `welcome_email` and the like) are replaced with short placeholders. Its manifest key `multisite` lists the sites (domain, path, prefix, posts), the spam and deleted users and the super admins; `counts` cover the main site.
- The WooCommerce profiles hold the same shop on every order storage: products by SKU (simple, variable with two variations, grouped, external, out of stock), product categories and tags, coupon `PBSAVE10`, customer `customer1` with three orders, a guest order, order items, notes and the lookup tables WooCommerce fills itself. Order dates and order keys are fixed. The manifest key `woocommerce` records the version, storage, sync mode, products, orders, coupons, customers and lookup table row counts.
  - `woo-legacy`: WordPress 5.0 with WooCommerce 3.9.5, orders as posts (before HPOS existed; no analytics tables).
  - `woo-posts`: WordPress 7.1 with current WooCommerce, HPOS tables present but orders stored as posts.
  - `woo-hpos`: the same with HPOS enabled and compatibility sync off (orders only in `wc_orders*`, placeholder posts kept).
  - `woo-hpos-sync`: HPOS enabled with sync on (orders in both storages).
- The `acf` profile is WordPress 7.1 with Advanced Custom Fields (free). Our own field groups (`group_pb_*`, fields `field_pb_*`) are attached to posts, the `category` taxonomy, users and comments, and cover every field type of the free plugin, including a group with sub fields and an empty date picker and date time picker. Values are written with `update_field()`. The manifest key `acf` records the version, the field groups (title, location, fields) and, for each object (`post:<slug>`, `term:category/<slug>`, `user:<login>`, `comment:<n>`), each field's raw saved value and its formatted value (WordPress objects as `{"class", "id"}`). `relationship_target` and `relationship_decoy` are two posts whose IDs are a substring of one another (decoy = `1` followed by the target's ID); one post relates to the target and another only to the decoy. ACF's own JSON writer exports each field group, merged with its fields and without the `modified` time, to `tests/fixtures/acf/json/<group key>.json`. ACF Pro fixtures are in the `acf-pro` profile (below).
- The `acf-pro` profile is WordPress 7.1 with ACF Pro 6.8.13. ACF Pro is not on wordpress.org: its plugin entry has `"source": "local"` and `"path_env": "PRESSBRIDGE_ACF_PRO_DIR"`, so the build mounts your own licensed copy read-only from the folder that variable names, activates it and checks that `ACF_VERSION` is `6.8.13` and `ACF_PRO` is set. The plugin is never copied into the repository. Without the variable, `composer fixtures:build -- acf-pro` stops with a message and `composer fixtures:build-all` skips the profile, leaving its committed files as they are (so CI never needs the plugin). Before the dump the build deletes the plugin's licence options, and it fails if a licence-shaped name is left in the dump, the manifest or an exported JSON file. Our field groups (`group_pbp_*`, fields `field_pbp_*`, layouts `layout_pbp_*`) cover repeater, flexible content (with a removed layout and a hidden row), clone (seamless and group, with and without prefix, in a repeater and a layout), gallery, a term, a user, a comment, options pages (`options`, `option`, `pbp_custom`, `pbp_sub`) and an ACF block `acf/pbp-team` (registered by `mu-plugins/pressbridge-acf-pro-block.php`). The manifest key `acf_pro` records `get_field()` for every seeded field, formatted and raw, plus the values seen inside the block's render callback. ACF's writer exports every group to `tests/fixtures/acf-pro/json/` (clones expanded); `tests/fixtures/acf-pro/json-unexpanded/group_pbp_clone.json` holds the same clone group built from the stored definitions, clones not expanded.
- Every build deletes options and network options whose value is long default prose (over 200 characters with at least 20 spaces, not serialized data, JSON or block markup; `upload_filetypes` is kept as a list) and prints their names. It then fails if a post, comment or term description longer than 200 characters is in the dump without our seed scripts having written it: text written by WordPress or a plugin must be deleted or replaced in the seed, never committed. Seed code that makes WordPress or a plugin create content (other than by activating a plugin, which is excluded automatically) sets `$GLOBALS['pb_seeded_paused'] = true` around that call.
- `manifest.json` records the facts tests assert against (IDs, counts, terms, menus, seeded passwords). It is measured from the built site; never edit it, or `dump.sql`, by hand. Rebuild instead. Its keys are sorted alphabetically at every level (lists keep their order), so compare structures with `assertEquals`, not by key order. ACF JSON exports omit ACF's `modified` key (a build time).
- In tests, extend `Tests\Integration\IntegrationTestCase` and call `$this->fixture('7.1')` to get a loaded fixture database and its manifest. Fixtures are reloaded fresh on first use in each test run; treat them as read-only within a run (a test that writes should use its own temporary data or wrap its writes in a transaction).
- **Hash vector files** `tests/fixtures/hashes/wp<branch>.json` (for example `wp68.json`) record password hashing as each WordPress version really behaves. `generated` holds hashes that version produced for fixed plaintexts; `checks` holds what that version's own password check answered (`accepts`) for those hashes, wrong plaintexts and hashes in other formats (MD5, bcrypt, argon2id, phpass, the `$wp$2y$` format); `application_passwords` holds the seeded application password (WordPress 5.6 and later); `skipped` lists rows that could not be produced, each with a reason. The `accepts` values are observations from that WordPress version, not what we think it should do, so a surprising value is data, not a bug in the file.
- Every vector file also records the fixed `wp-config.php` keys and salts (`salts`) of the fixture sites. No password hash depends on these; they are recorded for later cookie and nonce tests.
- The `accepts` values describe WordPress's hash-check functions, not complete login outcomes: steps such as trimming the typed password or normalising an application password's spaced display format happen elsewhere in WordPress. `needs_rehash` (WordPress versions that have `wp_password_needs_rehash()`) records whether that version would rehash the stored value.
- The bcrypt cost inside `$wp$2y$` hashes follows the build PHP's default (cost 12 on PHP 8.4, used for WordPress 7.0 and 7.1; cost 10 before), not a change in WordPress.
- On WordPress 5.6 and later, user `editor1` has one application password named `PressBridge fixture`, with the fixed plaintext `PBfixtureAppPassword0001`. It is listed in each manifest.
- Rebuilding a fixture changes only the salted hash values (and their derived rows); the plaintexts, labels and `accepts` outcomes stay the same unless WordPress behaves differently.

## Branches and versions
- `develop`: ongoing 2.x work (installable as `2.x-dev`). CI runs on every push here.
- `main`: stable code. Each release is merged from `develop` and tagged (`v2.0.0`, `v2.1.0`, ...).
- `1.x`: legacy line for Laravel 5.1–8. A 1.x line for Laravel 5.1 to 8 is deferred; we'll decide after the first months of 2.x, so tell us in an issue if you need it.
- Versions follow [Semantic Versioning](https://semver.org/). There's no `version` field in `composer.json`: Packagist reads versions from git tags.

## Maintainers
- Faizan Afzal ([@thefaizan](https://github.com/thefaizan), faizan@stallyons.com), [STALLYONS TECHNOLOGIES](https://www.stallyons.com).
- Issues get a first reply within 7 days, and pull requests a review within 14 days.
