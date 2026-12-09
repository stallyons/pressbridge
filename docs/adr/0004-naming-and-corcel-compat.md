# ADR-0004: Name, namespace and Corcel-compatible API

- Status: Accepted (2026-12-08)

## Decision
- **Product name:** PressBridge (the bridge between "Press" and Laravel). It doesn't use "WordPress" or "WooCommerce", in line with those trademark policies.
- **Availability (checked 2026-12-08):**
  - Packagist: no package called pressbridge (closest match `rssbridge/reserved`);
  - GitHub: two 1-star repos, unrelated.
- **Package:** `stallyons/pressbridge`.
- **Namespace:** `Stallyons\PressBridge\`.
- **Mirrored from Corcel:** sub-namespaces, class names, method and scope names, and config keys. A Corcel user migrates by replacing `Corcel\` with `Stallyons\PressBridge\`.
- **Deliberate differences:** listed in `docs/moving-from-corcel.md`.
- **Optional bridge:** `compat.corcel_aliases` registers `Corcel\*` class aliases (off by default; skipped when `jgrossi/corcel` is installed).
- **To do before launch:** the founder secures the `stallyons/pressbridge` repo name and the Packagist vendor `stallyons`. Optionally check a domain and an X/Twitter handle.
