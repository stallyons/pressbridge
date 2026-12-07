# Security Policy

## Supported versions
| Version | Supported |
|---|---|
| 2.x | ✅ |
| 1.x | ✅ security fixes only (from 1.0.0) |

## Reporting a vulnerability
**Please don't open a public issue.** Use GitHub's private vulnerability reporting: **Security → Report a vulnerability** on https://github.com/stallyons/pressbridge.

We will:
- acknowledge your report within **72 hours**;
- share an assessment within **7 days**;
- for high or critical issues, publish a fix and an advisory within **30 days**.

We credit reporters who wish to be named.

Authentication, password hashing and application-password code (`src/Auth`, `src/Hashing`) are the most sensitive areas. Reports there get top priority.
