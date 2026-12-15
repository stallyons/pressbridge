---
title: Upgrading
description: What changes when you move between PressBridge versions, one section per major version.
---

# Upgrading

PressBridge follows [Semantic Versioning](https://semver.org/). Minor and patch releases don't break your code. Each major version gets its own section below. The [changelog](https://github.com/stallyons/pressbridge/blob/main/CHANGELOG.md) lists every change.

Coming from Corcel? Read [Moving from Corcel](moving-from-corcel.md).

## 2.x

2.0.0 is the first stable release of PressBridge. There is no earlier stable version to upgrade from.

### From 2.0.0-beta.1 to 2.0.0

Update the constraint in `composer.json` to `^2.0` and run `composer update stallyons/pressbridge`. Two changes can affect a beta app:

- The `blocks.renderers` and `content.pipeline` config keys are now read. In the beta they were reserved and not read. If your `config/pressbridge.php` sets them, they now take effect. See [Configuration](reference/configuration.md).
- `$post->content` returns content that is not valid UTF-8 unprocessed when the shortcode parser rejects it, instead of throwing.

## 1.x

The 1.x line, for Laravel 5.1 to 8, is planned and not released yet. It is a separate line for older Laravel versions, not an earlier version of 2.x. See [Compatibility](reference/compatibility.md).
