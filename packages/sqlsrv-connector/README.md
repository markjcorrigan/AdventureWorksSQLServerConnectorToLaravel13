# lab/sqlsrv-connector

Small Laravel package that collects what the SQL Server lab (Phases 1 to 7) learned the hard way.
Local lab use only: it is not published anywhere.

## Install (path repository)

In the app's `composer.json`:

```json
"repositories": [{ "type": "path", "url": "packages/sqlsrv-connector", "options": { "symlink": true } }],
"require": { "lab/sqlsrv-connector": "*@dev" }
```

then `composer update lab/sqlsrv-connector`. The service provider is auto-discovered.
Optional: `php artisan vendor:publish --tag=sqlsrv-connector-config`.

## What is in it

| Class | Purpose |
|-------|---------|
| `Connector` | Wraps one named connection. `run()` retries only connection-type errors (never SQL errors, never inside a transaction) with exponential back-off. `health()` never throws. `procedure()`, `procedureSets()`, `procedureWithOutput()` for stored procedures (name whitelist, bound parameters). `isTransient()` classifies an exception. |
| `Repositories\EloquentRepository` | Search, whitelisted sorting and paging. Always orders (SQL Server needs it for OFFSET/FETCH) and adds the primary key as tie-breaker. |
| `Like` | Escapes `%`, `_`, `[` and `\` for T-SQL LIKE. Use with `Like::SQL_ESCAPE`. |
| `ErrorMessages::friendly()` | Turns foreign-key, unique, permission and truncation errors into plain sentences. |
| `QueryLog` | `DB::listen` log with connection, milliseconds and bindings; slow statements at WARNING. Enabled with `QUERY_LOG=true`. |

Config (`config/sqlsrv-connector.php`): default connection name, retry attempts and delay, query-log channel and slow threshold.

## Use

```php
class AdventureWorksConnector extends \Lab\SqlsrvConnector\Connector
{
    protected function defaultConnection(): string { return 'adventureworks'; }
}

$rows = app(AdventureWorksConnector::class)->run(fn ($db) => $db->table('SalesLT.Product')->count());

class ProductRepository extends \Lab\SqlsrvConnector\Repositories\EloquentRepository
{
    protected function model(): string { return Product::class; }
    protected function searchable(): array { return ['Name', 'ProductNumber']; }
    protected function sortable(): array { return ['ProductID', 'Name', 'ListPrice']; }
}
```

## Caveats learned in the lab

- Serving through threaded Apache (XAMPP, mod_php ZTS): run `php artisan config:cache`. Without it concurrent requests intermittently saw empty connection settings (login failures) and throughput fell about fivefold.
- The PHP driver returns every number as a string; cast in PHP.
- `datetime` accepts at most 3 fraction digits; Laravel writes milliseconds only; use `datetime2` and explicit strings for more.
- `->count()` on a query that already has an offset returns 0.
- The query log writes bindings in clear text: not for real data.

## Tests

`PureLogicTest` needs no database: from the app root, `vendor\bin\phpunit -c packages\sqlsrv-connector\phpunit.xml`.
The database-backed tests live in the application (`tests/`).
