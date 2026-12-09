# Security Policy

## Supported versions
| Version | Supported |
|---|---|
| 2.x | ✅ |
| 1.x | Planned: security fixes once 1.0.0 is released |

## Reporting a vulnerability
**Please don't open a public issue.** Use GitHub's private vulnerability reporting: **Security → Report a vulnerability** on https://github.com/stallyons/pressbridge.

We will:
- acknowledge your report within **72 hours**;
- share an assessment within **7 days**;
- for high or critical issues, publish a fix and an advisory within **30 days**.

We credit reporters who wish to be named.

The most sensitive areas are authentication, password hashing and application passwords, so reports there get top priority:

- `src/Hashing`;
- `src/Laravel/Auth`;
- the password, remember-token and application-password code in `src/Model/User.php`.
