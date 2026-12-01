# Third-party notices

This project is distributed under the MIT License (see `LICENSE`). It depends on
the following packages, installed with Composer and not committed to the
repository, so their license files stay inside `vendor/` after
`composer install`.

| Package | Version range | License | Project |
|---|---|---|---|
| `sabre/vobject` | ^4.6 | BSD-3-Clause | https://github.com/sabre-io/vobject |
| `sabre/xml` (dependency) | via sabre/vobject | BSD-3-Clause | https://github.com/sabre-io/xml |
| `sabre/uri` (dependency) | via sabre/vobject | BSD-3-Clause | https://github.com/sabre-io/uri |

## Why MIT is compatible with these dependencies

BSD-3-Clause is a permissive license. It allows redistribution in source and
binary form, including as part of a project distributed under different terms,
provided that three conditions are met:

1. the copyright notice, the list of conditions and the disclaimer are kept;
2. the names of the copyright holders and contributors are not used to endorse
   derived products without permission;
3. redistributions in binary form reproduce the notice in the documentation.

Because the packages are installed by the user with Composer and are never
merged into our source files, condition 1 is satisfied by the package itself:
the `LICENSE` file of each package stays in `vendor/`. We therefore do not need
to relicense anything and MIT remains valid for our own code.

## If you redistribute a ready-to-run copy

If you publish an archive that already contains `vendor/`, keep the license
files of the packages inside it. Deleting them would break BSD-3-Clause, not the
MIT license of this project. `THIRD-PARTY-NOTICES.md` should travel with such an
archive.

## Fonts loaded from Google Fonts

The default theme links the Ubuntu Sans, Roboto Condensed and Open Sans families
from Google Fonts. They are used under the SIL Open Font License 1.1. A parish
that must not depend on Google can remove the `<link>` from
`theme/layout.php` and either use the system font stack or self-host the font
files; see `theme/style.css`, the `--font-*` variables.
