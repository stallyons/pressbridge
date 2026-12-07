# Third-party notices

PressBridge is MIT-licensed. It is API-compatible with, and may contain portions adapted from, the projects below. Any source file that contains adapted code carries a header comment naming the project.

## Corcel

- Project: https://github.com/corcel/corcel (also corcel/acf, corcel/woocommerce)
- Used for: public API design (class, method and config names); possibly adapted code (marked per file)
- License: MIT. The full text follows, as required by the license.

```
MIT License

Copyright (c) 2019 Corcel

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## phpass (Portable PHP password hashing framework)

- Author: Solar Designer, https://www.openwall.com/phpass/
- Used for: the portable (`$P$` / `$H$`) hash algorithm, reimplemented in `src/Hashing/Phpass.php`
- License: public domain (as stated by the author)

## Not included

No source code from WordPress, WooCommerce or Advanced Custom Fields (all GPL) is included. Compatibility is implemented from public documentation and observed database behaviour (see `docs/adr/0003-clean-room.md`).
