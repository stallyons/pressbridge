# Contributing to PressBridge

Thanks for helping. Contributions of all sizes are welcome: bug reports, docs, tests and features.

## Ground rules
- Be kind; see the [Code of Conduct](CODE_OF_CONDUCT.md).
- **Never paste WordPress, WooCommerce or ACF source code** (GPL) into this MIT project. Describe the behaviour and write a test instead. See `docs/adr/0003-clean-room.md`.
- Security issues: see [SECURITY.md](SECURITY.md). Don't open a public issue.

## Workflow
1. Open an issue first for anything bigger than a small fix.
2. Fork, then branch from `develop` (features and fixes for Laravel 9–13) or from `1.x` (legacy fixes only). Open pull requests against `develop`. `main` only receives release merges.
3. Write a failing test, make it pass, and keep the code PHP 8.0-compatible on `develop` and PHP 5.5-compatible on `1.x`. Tests must run on PHPUnit 9.6–12: name methods `test_*`, keep data providers `public static`, and write each piece of metadata both as a doc comment and as an attribute (e.g. `@dataProvider cases` plus `#[DataProvider('cases')]`). The two must match one for one, because PHPUnit 10+ ignores the doc comment once any attribute is present. See `docs/adr/0005-testing-and-quality.md`.
4. Run `composer test`, `composer analyse` and `composer format`.
5. Use [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`...), and add a line to `CHANGELOG.md` under *Unreleased*.
6. Open a PR using the template.

## Branches and versions
- `develop`: ongoing 2.x work (installable as `2.x-dev`). CI runs on every push here.
- `main`: stable code. Each release is merged from `develop` and tagged (`v2.0.0`, `v2.1.0`, ...).
- `1.x`: legacy line for Laravel 5.1–8 (created after 2.0.0).
- Versions follow [Semantic Versioning](https://semver.org/). There's no `version` field in `composer.json`: Packagist reads versions from git tags.

## Maintainers
- Stallyons Technologies (maintainer names and weekly time budget to be published before 2.0.0).
- We aim to triage issues within 7 days and review PRs within 14 days.
