# ADR-0005: Testing, static analysis and code style (2.x)

- Status: Accepted (2026-12-08)

## Context
The 2.x line supports Laravel 9 on PHP 8.0 through Laravel 13 on PHP 8.5 (ADR-0002), and one test suite has to pass on every CI cell. Quality targets: coverage of at least 95% for `src/Hashing` and `src/Auth` and at least 85% overall, PHPStan with zero errors, and Pint passing.

No single major version of PHPUnit, or of Pest, works with every Laravel version we support (checked on Packagist, 2026-12-08):

| Laravel | Orchestra Testbench | PHPUnit accepted |
|---|---|---|
| 9 | 7.x | 9.6 |
| 10 | 8.x | 9.6, 10.5 |
| 11 | 9.x | 10.5, 11.5, 12.0 |
| 12 | 10.x | 10.5, 11.5, 12.x |
| 13 | 11.x | 11.5.50+, 12.5.8+ |

## Decision
1. **Framework: PHPUnit**, written so the same tests run on PHPUnit 9.6 through 12.
2. **Dev requirements:** `phpunit/phpunit: ^9.6 || ^10.5 || ^11.5 || ^12.5` and `orchestra/testbench: ^7.0 || ^8.0 || ^9.0 || ^10.0 || ^11.0`. Composer resolves the right pair for each cell. PHPUnit 13 stays out until Testbench accepts it.
3. **Portable test style:**
   - Tests are classes that extend the package's base `TestCase`, with methods named `test_*`. No `@test` annotations and no APIs only available in PHPUnit 10+.
   - Data providers are `public static`.
   - Metadata is written in both forms: the doc-comment form, which PHPUnit 9.6 reads, and the attribute form, which 10+ reads. For example `@dataProvider cases` with `#[DataProvider('cases')]`, and `@group TC-012` with `#[Group('TC-012')]`. PHP 8.0 parses attributes, so this is safe on every cell. The two forms must match one for one: as soon as a method or class has any attribute, PHPUnit 10+ ignores its doc-comment metadata, so a missing attribute (e.g. a `@group` with no `#[Group]`) is silently lost.
4. **Test case IDs:** every test carries its test-case ID as a group (`TC-xxx`), so `--group TC-012` runs a single case.
5. **Two config files:** `phpunit.xml.dist` (PHPUnit 10+ schema) and `phpunit-9.xml.dist` (PHPUnit 9.6 schema). `composer test` picks one based on the installed PHPUnit version.
6. **Test suites:**
   - `Unit`: no database (hashers, parsers, value objects).
   - `Integration`: real MySQL or MariaDB, loaded from WordPress fixture dumps. SQLite is used only where a test doesn't depend on WordPress's MySQL schema. The plain-PHP bootstrap is tested here, without Testbench.
   - `Laravel`: Orchestra Testbench (service provider, config, user provider, guards).
7. **Coverage:**
   - Measured with pcov on one CI cell only (PHP 8.4, Laravel 13, MySQL 8.4). Every other cell runs without coverage.
   - A check fails the build if `src/Hashing` or `src/Auth` drops below 95%, or the total drops below 85%.
8. **Static analysis:**
   - PHPStan 2 with Larastan 3 at **level 8**, with no baseline, covering `src/`.
   - Runs once per build (PHP 8.4, Laravel 13).
9. **Code style:** Pint with the `laravel` preset and no custom rules, run once per build (PHP 8.4).
10. **Fallback:** if Larastan or Pint can't be installed on the PHP 8.0 cells, they move out of `require-dev` and are installed only in the static-analysis job.

**Rejected alternatives:**
- *Pest 1 → 4.* Laravel 9 would need Pest 1, which hasn't been released since 2023, and configuration differs between Pest majors. CI could break for reasons unrelated to the package.
- *Dropping Laravel 9 and 10 to use one modern framework version.* The 2.x support range is fixed by ADR-0002.

## Consequences
- Contributors write each test's metadata twice (doc comment and attribute). The PR template and CONTRIBUTING point this out.
- Two PHPUnit config files must be kept in step.
- Static analysis and coverage run on one cell, which saves CI minutes. Version-specific type issues on older cells show up as test failures, not PHPStan errors.
- PHPStan level 9 is revisited after 2.0.0; its `mixed` strictness clashes with Eloquent's magic attributes.
- The 1.x line (Laravel 5.1–8, PHPUnit 4.8–9) gets its own ADR when the backport starts.
