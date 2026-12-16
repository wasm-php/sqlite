# Wasm PHP: SQLite

Run an in-memory SQLite database in plain PHP with a standalone adapter for the pinned SQLite WebAssembly binary. No native SQLite extension is required.

## Requirements

- 64-bit PHP 8.4 or newer.
- [Wasm PHP](https://github.com/wasm-php/wasm-php) installed with Composer.

## Installation

```sh
composer require wasm-php/sqlite
```

## Getting Started

```php
<?php
require __DIR__.'/vendor/autoload.php';

$engine = SQLite\Sqlite::create();
$db = $engine->open(__DIR__.'/app.sqlite');

try {
    $db->exec('CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY, total INTEGER)');
    $db->exec('INSERT INTO orders VALUES (?, ?)', [1, 60]);
    echo $db->query('SELECT total FROM orders')[0]['total'], PHP_EOL; // 60
    $db->save();
} finally {
    $db->close();
}
```

`open()` without a path creates an in-memory database. With a path, an existing snapshot is loaded, or a new database is created if the file does not exist.

## Choosing the runtime

`SQLite\Sqlite::create()` wraps the SQLite WebAssembly module. You can choose how Wasm PHP runs it.

### Default interpreter

```php
$engine = SQLite\Sqlite::create();
```

Uses the in-memory interpreter by default. Good for tests, small scripts, and environments without a writable cache directory.

### Explicit interpreter

```php
$engine = SQLite\Sqlite::create(
    engine: new Wasm\Runtime(),
);
```

Same as the default, but makes the runtime explicit. You can pass runtime configuration here.

### AOT cache

```php
$engine = SQLite\Sqlite::create(
    engine: new Wasm\Runtime(cache_dir: '/path/to/private-cache'),
);
```

Compiles the bundled SQLite module ahead of time and caches generated PHP. Use a private writable directory outside the web root. The cache is shared by every database opened from this engine.

### Precompiled factory

Compile the bundled SQLite binary with `wasm2php`:

```sh
mkdir -m 700 build-sqlite
php vendor/bin/wasm2php \
  vendor/wasm-php/sqlite/sqlite3.wasm \
  -o build-sqlite/module.php
```

Create the engine from the generated factory:

```php
$factory = require __DIR__.'/build-sqlite/module.php';
$engine = SQLite\Sqlite::create(factory: $factory);

$db = $engine->open(__DIR__.'/app.sqlite');
```

Keep `runtime.php` beside `module.php`. Use a fresh output directory when recompiling.

Passing both `engine:` and `factory:` throws `InvalidArgumentException`.

## Engine and connections

Create one engine, then open as many independent databases as needed:

```php
$engine = SQLite\Sqlite::create();

$orders = $engine->open(__DIR__.'/orders.sqlite');
$analytics = $engine->open(__DIR__.'/analytics.sqlite');
$scratch = $engine->open(); // in-memory only
```

Each `open()` returns a separate `SQLite\Database` connection. Closing one handle does not close the others. Transactions and snapshots belong to one handle at a time.

```php
try {
    $orders->exec('CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY, total INTEGER)');
    $orders->exec('INSERT INTO orders VALUES (?, ?)', [1, 60]);

    $analytics->exec('CREATE TABLE IF NOT EXISTS totals(total INTEGER)');
    $analytics->exec('INSERT INTO totals VALUES (?)', [100]);

    $scratch->exec('CREATE TABLE temp(value INTEGER)');

    $orders->save();
    $analytics->save();
} finally {
    $orders->close();
    $analytics->close();
    $scratch->close();
}
```

## API

### `SQLite\Sqlite`

```php
SQLite\Sqlite::create(
    ?Wasm\Runtime $engine = null,
    ?callable $factory = null,
): SQLite\Sqlite

$engine->open(?string $path = null): SQLite\Database
```

`create()` prepares the shared SQLite WebAssembly engine. `open()` creates a new connection to an in-memory database or to a snapshot file.

### `SQLite\Database`

```php
$db->query(string $sql, array $params = [], int $max_rows = 10000): array
$db->exec(string $sql, array $params = []): int
$db->transaction(callable $fn): mixed
$db->save(?string $path = null): void
$db->close(): void
```

- `query()` runs a `SELECT` and returns rows as associative arrays.
- `exec()` runs `INSERT`, `UPDATE`, `DELETE`, `CREATE`, and other statements. It returns the number of affected rows.
- `transaction()` runs the callback inside `BEGIN` and `COMMIT`, rolling back if an exception is thrown.
- `save()` writes the current database snapshot to the given path or to the path passed to `open()`.
- `close()` releases the SQLite connection handle.

Only one SQL statement is accepted per call. Parameters must be a positional list. Row limits prevent unbounded result reads.

### `SQLite\SqliteBlob`

```php
new SQLite\SqliteBlob(string $bytes)
```

Use `SqliteBlob` to bind binary values instead of text.

## Queries

```php
$engine = SQLite\Sqlite::create();
$db = $engine->open();

try {
    $db->exec('CREATE TABLE items(id INTEGER PRIMARY KEY, total INTEGER, name TEXT)');
    $db->exec('INSERT INTO items VALUES (?, ?, ?)', [1, 60, 'first']);
    $db->exec('INSERT INTO items VALUES (?, ?, ?)', [2, 40, 'second']);

    $rows = $db->query('SELECT id, total, name FROM items ORDER BY id');
    foreach ($rows as $row) {
        echo $row['id'], ': ', $row['name'], ' = ', $row['total'], PHP_EOL;
    }

    $updated = $db->exec('UPDATE items SET total = ? WHERE id = ?', [50, 2]);
    echo $updated, PHP_EOL; // 1
} finally {
    $db->close();
}
```

## Transactions

```php
$db->transaction(function ($db) {
    $db->exec('INSERT INTO items VALUES (?, ?, ?)', [3, 75, 'third']);
    $db->exec('INSERT INTO items VALUES (?, ?, ?)', [4, 25, 'fourth']);
});
```

If the callback throws, the transaction is rolled back and the exception is rethrown.

## Persistence

SQLite normally uses a database file directly. This adapter runs the database in memory and persists snapshots explicitly:

- `open($path)` loads an existing snapshot file, or creates a new database when the file does not exist.
- Queries and writes happen in memory.
- `save()` writes the complete database snapshot to disk atomically.
- Changes are lost if the process exits without `save()`.
- Snapshots are not intended for concurrent writers.

Snapshots contain application data, so restrict file permissions:

```php
$db = $engine->open(__DIR__.'/private/app.sqlite');
try {
    $db->exec('INSERT INTO items VALUES (?, ?, ?)', [5, 90, 'fifth']);
    $db->save();
} finally {
    $db->close();
}
```

If you need live file-backed SQLite with concurrent writers, use PHP's native SQLite extension or a WASM build with a filesystem VFS.

## Limits and errors

- `query()` defaults to 10,000 rows. Pass a larger `max_rows` explicitly or add `LIMIT` to the query.
- Snapshot size is limited to 16 MiB.
- SQL execution errors throw `RuntimeException`.
- Invalid parameters or paths throw `InvalidArgumentException`.
- `save()` requires a path passed to `open()` or supplied directly to `save()`.
- Calling `query()`, `exec()`, or `save()` after `close()` throws `RuntimeException`.

## Testing

```sh
composer install
composer test
```

For AOT testing:

```sh
php tests/smoke.php /path/to/private-cache
```

## License

GPL-3.0-or-later. See [License and third-party notices](docs/LEGAL.md) and [LICENSE](LICENSE).
