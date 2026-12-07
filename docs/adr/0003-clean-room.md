# ADR-0003: Clean-room implementation of WordPress behaviour

- Status: Accepted (2026-12-08)

## Context
WordPress, WooCommerce and ACF are GPL-2.0-or-later. Copying or translating their PHP into an MIT package would make PressBridge a derivative work and break the MIT license.

## Decision
- **Allowed sources:**
  - public documentation (developer.wordpress.org, make.wordpress.org posts, WooCommerce developer docs);
  - the published block grammar specification;
  - database inspection;
  - black-box behaviour: run real WordPress via Docker/WP-CLI and store the *outputs* (hashes, rendered HTML, DB rows) as test fixtures.
- **Not allowed:** pasting, porting or line-by-line translating WordPress, WooCommerce or ACF source code into `src/`. Reading WP source to *understand* behaviour is unavoidable and acceptable; the code we write must be our own expression, driven by tests.
- **Also allowed:** Corcel (MIT) and phpass (public domain) may be adapted, with attribution.

## Consequences
- Fixture-building scripts (`tests/fixtures/build/`) are a first-class part of the project.
- Code review checks for copied GPL code in hashing, autop and block parsing.
