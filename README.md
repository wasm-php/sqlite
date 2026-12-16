# Wasm PHP: SQLite

Run an in-memory SQLite database in plain PHP with a standalone adapter for the pinned SQLite WebAssembly binary. No native SQLite extension is required.

## Requirements

- 64-bit PHP 8.4 or newer.
- [Wasm PHP](https://github.com/wasm-php/wasm-php) installed with Composer.

## Getting Started

```sh
composer require wasm-php/sqlite
```

```php
<?php
require __DIR__.'/vendor/autoload.php';

$db = SQLite\Sqlite::open(__DIR__.'/app.sqlite');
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

For ahead-of-time compilation, pass a runtime with a private cache directory outside the web root:

```php
$db = SQLite\Sqlite::open(
    __DIR__.'/app.sqlite',
    new Wasm\Runtime(cache_dir: '/path/to/private-cache'),
);
```

## Usage

### Queries

```php
$db = SQLite\Sqlite::open();
try {
    $db->exec('CREATE TABLE items(id INTEGER PRIMARY KEY, total INTEGER)');
    $db->exec('INSERT INTO items VALUES (?, ?)', [1, 60]);

    $rows = $db->query('SELECT id, total FROM items WHERE id = ?', [1]);
    echo $rows[0]['total'], PHP_EOL; // 60
} finally {
    $db->close();
}
```

- `open(?string $path = null, ?Wasm\Runtime $runtime = null): Sqlite`
- `query(string $sql, array $params = [], int $max_rows = 10000): array`
  - Returns associative rows.
- `exec(string $sql, array $params = []): int`
  - Returns the number of affected rows.
- `transaction(callable $fn): mixed`
  - Runs the callback inside `BEGIN` / `COMMIT`, rolling back on exception.
- `save(?string $path = null): void`
  - Saves the database snapshot to the given path or the path passed to `open()`.
- `close(): void`

Only one SQL statement is accepted per call. Parameters must be a positional list. Row limits prevent unbounded result reads. Use `new SQLite\SqliteBlob($bytes)` to bind binary values.

### Persistence

SQLite normally uses a database file directly. This adapter runs the database in memory and persists snapshots explicitly:

- `open($path)` loads an existing snapshot file, or creates a new database when the file does not exist.
- Queries and writes happen in memory.
- `save()` writes the complete database snapshot to disk atomically.
- Changes are lost if the process exits without `save()`.
- Snapshots are not intended for concurrent writers.

Snapshots contain application data, so restrict file permissions.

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
