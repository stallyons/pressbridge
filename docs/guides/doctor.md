---
title: Doctor
description: Check your PressBridge setup with the pressbridge:doctor command, or run the same checks in plain PHP.
---

# Doctor

[Back to the docs index](../index.md)

`pressbridge:doctor` checks your setup and prints a table you can paste into a bug report:

```bash
php artisan pressbridge:doctor
php artisan pressbridge:doctor --connection=wordpress_shop
```

The command (`DoctorCommand`) is registered by the service provider in the console. Without `--connection`, it checks the connection PressBridge models use. It reports:

| Check | What it shows |
|---|---|
| Connection | The connection name, its driver and how long `select 1` took (including connecting) |
| Table prefix | The prefix, and on a multisite sub-site (`wp_2_`) the base prefix its users and network tables use |
| Core tables | Which of the 12 core WordPress tables are missing or unreadable (either one fails) |
| Multisite | Whether the database holds a network, and which network tables it has |
| WordPress | The `db_version` option, whether any WordPress 6.8+ `$wp$` hashes exist, and `auth.wordpress_version` |
| ACF | How many ACF field groups the site has, how many field definitions PressBridge finds (database, local JSON and PHP groups), and whether each `acf.json_paths` folder exists, shown by its folder name only; it warns when a folder is missing |
| WooCommerce | The WooCommerce version, the order storage the store uses (`hpos` or `posts`), `woocommerce.order_storage`, and whether order sync is on |
| Password hashes | How many users have each hash format; it warns about legacy MD5 hashes and unknown formats |
| Corcel aliases | Whether `compat.corcel_aliases` is on; it warns when Corcel is still installed |

The doctor only reads. It never prints password hashes, email addresses, option values (other than version numbers and yes/no settings), hosts, user names, passwords or error messages. When something fails, it shows the error type and code only, for example `QueryException (code 1045): could not connect`. The hash formats are counted inside the database, so no hash ever leaves it.

**Exit codes:** `0` when no check fails (warnings are fine), `1` when at least one does. You can use it in a deploy script.

Without Laravel, run the same checks in PHP:

```php
use Stallyons\PressBridge\Diagnostics\Doctor;

$report = (new Doctor)->run(); // or ->run('shop')

foreach ($report->checks() as $check) {
    echo $check->name(), ': ', $check->status(), ', ', $check->detail(), PHP_EOL;
}

exit($report->passed() ? 0 : 1);
```

`run()` returns a `Report`, and `passed()` is true when no row failed. Each row is a `Check`: `name()`, `detail()` and `status()`, which is one of `Check::OK`, `Check::WARN`, `Check::FAIL` and `Check::INFO` (`ok`, `warn`, `fail`, `info`).
