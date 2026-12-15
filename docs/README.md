# PressBridge documentation

Start with the [README](../README.md) for installation and the quick start.

## Guide

- [Posts](guide/posts.md): reading posts, scopes, post types, creating and updating posts, shortcodes.
- [Meta](guide/meta.md): reading and writing meta, meta casts and aliases, eager loading, meta queries.
- [Media](guide/media.md): featured images, attachments, image sizes, upload base URL (CDN).
- [Taxonomies](guide/taxonomies.md): categories, tags, custom taxonomies, category trees, post filters, writing terms.
- [Comments](guide/comments.md): reading comments and writing them with `Comment::compose()`.
- [Users and authentication](guide/users-and-auth.md): users, roles and capabilities, passwords, Laravel logins, application passwords.
- [WooCommerce](guide/woocommerce.md): products, orders on HPOS or classic storage, items, coupons, customers.
- [ACF fields](guide/acf.md): typed ACF values on posts, terms, users and comments, field types, `whereAcf()`, local JSON and PHP field groups, custom types.
- [ACF Pro fields](guide/acf-pro.md): repeater, flexible content, clone and gallery fields, options pages, ACF block values, the `whereAcf()` row wildcard, and how results differ from `get_field()`.
- [Options and menus](guide/options-and-menus.md): site options and navigation menus.
- [Connections](guide/connections.md): several WordPress databases, and PressBridge without Laravel.
- [Content and blocks](guide/content.md): `$post->rendered_content`, the content pipeline, parsing and rendering blocks (ACF and reusable blocks included), paragraphs for classic content.
- [Doctor](guide/doctor.md): the `pressbridge:doctor` setup check.

## Moving and decisions

- [Moving from Corcel](moving-from-corcel.md): the find-and-replace, the Corcel aliases and every deliberate difference.
- [Architecture decisions](adr/): the records behind the license, the release lines, the clean-room rule, the naming and the testing approach.
