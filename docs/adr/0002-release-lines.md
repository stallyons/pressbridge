# ADR-0002: Two release lines (2.x modern, 1.x legacy)

- Status: Accepted (2026-12-08)

## Context
The founder requires support from Laravel 5.1 to 13:
- Laravel 5.1 needs PHP 5.5.9, while Laravel 13 needs PHP 8.3+.
- Illuminate APIs changed across that range (e.g. `$dates` removed in Laravel 10, string/array helpers removed in Laravel 6).

One codebase across PHP 5.5–8.5 would be hard to read and slow to change. Corcel itself used one major version per Laravel version (2.1–9.x).

## Decision
Two lines in one repo, under one package name; Composer picks the line from the installed Laravel:

| Line | Branch | Laravel | PHP | Syntax rule |
|---|---|---|---|---|
| 2.x | `develop` (work), `main` (releases) | 9–13 | 8.0–8.5 | PHP 8.0 syntax |
| 1.x | `1.x` | 5.1–8 | 5.5.9–8.1 | PHP 5.5 syntax |

- 2.x ships first (2.0.0). 1.x (1.0.0) is a backport of the 2.0 feature set, released after 2.0.0.
- The test suite and fixtures are shared in spirit. Each line has its own CI matrix.

## Consequences
- Roughly 30–40% extra effort for 1.x (tracked in the WBS).
- 1.x targets Laravel versions that are end-of-life upstream, and the README says so.
- After 1.0.0, 1.x gets bug and security fixes only.
- New features land in 2.x first.

## Branching (added 2026-12-08)
- Day-to-day 2.x work lands on `develop` (Composer `2.x-dev`). CI runs on pushes to `develop`, and can also be started by hand.
- `main` holds released code only: `develop` is merged into `main` for each release and the merge is tagged `vX.Y.Z` (SemVer).
- Versions come from git tags; `composer.json` has no `version` field.
- First tag: `v2.0.0` at launch.
