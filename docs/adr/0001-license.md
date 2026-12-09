# ADR-0001: License is MIT

- Status: Accepted (2026-12-08)

## Context
PressBridge is STALLYONS TECHNOLOGIES' flagship open-source project; its goal is adoption and brand visibility. Laravel, most Laravel packages (Spatie, etc.) and Corcel are MIT. We want to be free to adapt Corcel code.

## Options considered
| Option | Result |
|---|---|
| **MIT** | Most permissive and the Laravel-ecosystem norm. Companies can adopt it without a legal review. Compatible with reusing Corcel (MIT) code if the notice is kept. |
| Apache-2.0 | Adds a patent grant, but is less common in Laravel and its NOTICE handling adds friction. No patent risk exists here. |
| GPL/LGPL/AGPL | Would scare off commercial Laravel users, the exact audience we want to reach. |

## Decision
MIT, copyright "STALLYONS TECHNOLOGIES". Corcel's MIT notice is kept in `THIRD_PARTY_NOTICES.md`.

## Consequences
Anyone, including competitors, may fork the package. That's acceptable: the value to STALLYONS TECHNOLOGIES is the reputation of being the maintainer.
