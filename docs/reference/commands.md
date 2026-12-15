---
title: Artisan commands
description: The pressbridge:doctor and pressbridge:from-corcel Artisan commands, their options and their exit codes.
---

# Artisan commands

The service provider registers two commands when the app runs in the console. They need `illuminate/console`, which Laravel includes.

## `pressbridge:doctor`

Checks the WordPress database connection, tables and data formats. It only reads, and never prints secrets.

```bash
php artisan pressbridge:doctor
php artisan pressbridge:doctor --connection=wordpress_shop
```

| Option | Meaning |
|---|---|
| `--connection=` | The database connection to check. Default: the one PressBridge models use. |

| Exit code | Meaning |
|---|---|
| `0` | No check failed. Warnings are fine. |
| `1` | At least one check failed. |

Class: `Stallyons\PressBridge\Laravel\Console\DoctorCommand`. Without Laravel, run the same checks with `Stallyons\PressBridge\Diagnostics\Doctor`. See [Doctor](../guides/doctor.md) for every check and its output.

## `pressbridge:from-corcel`

Lists the Corcel references in your app and, after you confirm, rewrites the safe ones.

```bash
php artisan pressbridge:from-corcel --dry-run
php artisan pressbridge:from-corcel
php artisan pressbridge:from-corcel --path=src --path=modules/Blog
```

| Option | Meaning |
|---|---|
| `--dry-run` | List the references and change nothing. |
| `--force` | Rewrite without asking. |
| `--path=*` | A folder or file to read, relative to the app's base path. Repeatable. Replaces the default folders. |

Without `--path`, it reads `app`, `config`, `routes`, `database`, `bootstrap`, `tests`, `resources/views` and the root `composer.json`.

| Exit code | Meaning |
|---|---|
| `0` | Nothing is left to rewrite or change by hand. Notices don't count. |
| `1` | With `--dry-run`: something is left to rewrite or change by hand, or a PHP file that mentions Corcel does not parse. Without it: `manual` items remain, or a file could not be handled. Also `1` when you decline the confirmation, or when there is no terminal (`--no-interaction`) and no `--force`: it prints the list and writes nothing. |

Class: `Stallyons\PressBridge\Laravel\Console\FromCorcelCommand`. See [What the command changes](../moving-from-corcel.md#2-what-the-command-changes) for each kind of row it prints.
