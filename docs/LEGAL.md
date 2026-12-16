# License and third-party notices

## License

SPDX-License-Identifier: GPL-3.0-or-later

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

The complete license is supplied in [LICENSE](../LICENSE). See also https://www.gnu.org/licenses/gpl-3.0.html.

When conveying covered binaries or generated PHP containing GPL-covered runtime code, preserve notices, supply the GPL text, and provide Corresponding Source using a method permitted by GPLv3. Include build and installation scripts as required. Private use does not itself require publication. Generated modules load copies of the runtime; assess the licensing of the distributed combination. No additional linking or output exception is granted here.

## Third-party notices

| Component | Upstream licensing | Role |
|---|---|---|
| SQLite | Public domain dedication (upstream SQLite core) | Bundled `sqlite3.wasm` |
| Emscripten | MIT and University of Illinois/NCSA licensing in upstream project; individual components may differ | Possible compiled support code |

The bundled binary is copied unchanged from the Wasm PHP core example. SHA-256: `2ee8f3dab694532afc8840e07703127287662d08b74e6ff50491ce63f00d5752`.

Upstream references: [SQLite copyright](https://sqlite.org/copyright.html), [Emscripten](https://github.com/emscripten-core/emscripten), [SQLite](https://sqlite.org/).

This inventory is not a substitute for upstream notices. Verify provenance and include verbatim notices when redistributing the bundled binary.
