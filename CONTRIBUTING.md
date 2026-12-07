# Contributing to PressBridge

Thanks for helping. Contributions of all sizes are welcome: bug reports, docs, tests and features.

## Ground rules
- Be kind; see the [Code of Conduct](CODE_OF_CONDUCT.md).
- **Never paste WordPress, WooCommerce or ACF source code** (GPL) into this MIT project. Describe the behaviour and write a test instead. See `docs/adr/0003-clean-room.md`.
- Security issues: see [SECURITY.md](SECURITY.md). Don't open a public issue.

## Workflow
1. Open an issue first for anything bigger than a small fix.
2. Fork, then branch from `main` (features and fixes for Laravel 9–13) or from `1.x` (legacy fixes only).
3. Write a failing test, make it pass, and keep the code PHP 8.0-compatible on `main` and PHP 5.5-compatible on `1.x`.
4. Run `composer test`, `composer analyse` and `composer format`.
5. Use [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`...), and add a line to `CHANGELOG.md` under *Unreleased*.
6. Open a PR using the template.

## Maintainers
- Stallyons Technologies (maintainer names and weekly time budget to be published before 2.0.0).
- We aim to triage issues within 7 days and review PRs within 14 days.
