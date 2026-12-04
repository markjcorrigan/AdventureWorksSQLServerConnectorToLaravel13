# SQL Server Connector Lab: Laravel 13 + Livewire

## Purpose

Learning and QA exercise: build, pressure test and quality assure a Laravel-based connector to SQL Server. Not a business solution.

## Decisions

1. Project root: `C:\xampp\htdocs\sqlsrv-lab` (Git Bash: `/c/xampp/htdocs/sqlsrv-lab`), decided 2026-12-04. Local practice environment only, no production data, accessible only to Mark. Claude Code has full control of this folder.
2. Stack: Laravel 13, Livewire 12, Spatie laravel-permission, XAMPP (Apache, PHP), native Laravel `sqlsrv` driver.
3. Demo database: `AdventureWorksLT` first, full `AdventureWorks` OLTP for load testing, `WideWorldImporters` later (temporal tables, JSON, columnstore).
4. Source: Microsoft `sql-server-samples` GitHub repo, `.bak` files.
5. Terminal: Git Bash or PowerShell. Raw commands, no prompt prefixes. Heredocs for file writes.
6. Documents: produced as `.md`, converted to `.docx` with pandoc.

## Working agreement for Claude Code

1. Ask for folder access once per session. After approval, work autonomously inside `htdocs`.
2. Nothing outside `C:\xampp\htdocs` is touched without asking (SQL Server, `php.ini` and Apache config changes are confirmed first).
3. Update this file at the end of each phase (status table below).
4. At the end of each phase, after the tests pass and this file is updated, commit and push to `origin main` (repo: `markjcorrigan/AdventureWorksSQLServerConnectorToLaravel13`, public). Run git from `C:\xampp\htdocs\sqlsrv-lab`, not `htdocs`. Before each push check `git status --short` for stray files and that nothing secret is staged (`.env`, passwords, `database/database.sqlite`, `*.jsonl` and `tools/k6/k6.exe` are ignored and must stay so).

## Environment checklist (known failure points)

1. XAMPP PHP version is 8.3 or later (Laravel 13 requirement).
2. SQL Server Developer/Express running, TCP/IP on 1433, mixed-mode auth.
3. Dedicated SQL login `laravel_user`, not `sa`.
4. Microsoft ODBC Driver 18 installed. Encryption is on by default, so local dev needs `TrustServerCertificate=true`.
5. `php_pdo_sqlsrv` and `php_sqlsrv` DLLs match PHP version, x64, thread-safe (TS), enabled in `php.ini`, Apache restarted.
6. Verify: `php -m | grep -i sqlsrv`

## Phases

1. Environment: SQL Server, ODBC 18, PHP drivers, restore `AdventureWorksLT`.
2. Scaffold: `composer create-project laravel/laravel .`, then `composer require livewire/livewire:^12` and `spatie/laravel-permission`.
3. Connection: `.env` settings, `php artisan db:show`, tinker smoke test.
4. Connector layer: service class plus repository layer, models mapped to `SalesLT.*` schema tables.
5. Edge cases: schema-qualified tables, `TOP` vs `LIMIT` pagination, `uniqueidentifier` and `datetime2` casting, transactions, stored procedures, read-only vs write permissions, connection failure and retry handling.
6. QA: Pest or PHPUnit against a separate restored copy of the database, seeded edge cases, `DB::listen` query logging.
7. Pressure testing: k6 or Apache Bench against Livewire pages and API endpoints, using full `AdventureWorks`.
8. Optional: package the connector as a local Composer package.
9. Added later at Mark's request: Spatie roles and permissions (login, viewer/editor/admin/Super Admin).

## .env reference

```
DB_CONNECTION=sqlsrv
DB_HOST=127.0.0.1
DB_PORT=1433
DB_DATABASE=AdventureWorksLT
DB_USERNAME=laravel_user
DB_PASSWORD=change_me
DB_TRUST_SERVER_CERTIFICATE=true
```

## Status

| Phase | Status | Notes |
|-------|--------|-------|
| 1. Environment | Done (2026-12-04) | PHP 8.5.8, SQL Server 2025 Developer, ODBC 18, sqlsrv drivers 5.13.3 |
| 2. Scaffold | Done (2026-12-04) | Laravel 13.45.0, Livewire 4.x, Spatie permission 8.x |
| 3. Connection | Done (2026-12-04) | `adventureworks` connection reads `SalesLT.Product` (295 rows) |
| 4. Connector layer | Done (2026-12-04) | Models, repositories, connector service, CRUD UI for Products, Categories, Customers; Orders read-only |
| 5. Edge cases | Done (2026-12-04) | 25 checks via `php artisan lab:edge-cases`, all pass |
| 6. QA | Done (2026-12-04) | 108 PHPUnit tests (363 assertions, about 23 s) on `AdventureWorksLT_Test`, all pass |
| 7. Pressure testing | Done (2026-12-04) | 14 endpoints x 1/16/64 users, signed-in Livewire journeys, chaos run; see Phase 7 results |
| 8. Local package | Done (2026-12-04) | `lab/sqlsrv-connector` (path repository), wired into the app, 13 package tests |
| 9. Roles and permissions | Done (2026-12-04) | Spatie roles, login, Super Admin; 29 permission tests; whole suite 137 tests |

## Log

### 2026-12-04: Phase 1 environment check (read-only)

| Check | Result |
|-------|--------|
| PHP | 8.5.8 CLI, ZTS, x64, at `C:\xampp\php\php.exe`. Meets the 8.3+ requirement. |
| sqlsrv DLLs | Not in `C:\xampp\php\ext`. `php -m` shows no sqlsrv. |
| SQL Server service | None found (no MSSQL* or SQLBrowser service). |
| ODBC driver | Only the legacy `SQL Server` driver. ODBC Driver 18 is not installed. |

Open points:
1. PHP 8.5 needs a matching Microsoft Drivers for PHP release (8.5, x64, TS). Confirm one exists before downloading.
2. SQL Server Developer/Express must be installed (or an existing instance pointed to), then `laravel_user` created.
3. Resolved: project root is `sqlsrv-lab`.

### 2026-12-04: decisions and install attempt

- Decided: install SQL Server 2022 Developer. Root is `sqlsrv-lab`. Stack adds Livewire 12 and Spatie permission.
- Requirement: AdventureWorks data lives in another Desktop folder. The app in `sqlsrv-lab` must access it from there. Folder not yet identified (no `*adventure*` or `*.bak` found under Desktop).
- `winget install Microsoft.SQLServer.2022.Developer --silent` failed with exit code 3762504530. The shell is not elevated, and the SQL Server installer needs administrator rights.
- Tools present: Composer 2.9.3, Node 24.13, winget 1.12. Laravel installer not checked yet.
- Elevated `winget install` of SQL Server 2022 Developer crashed: the GUI bootstrapper threw a WPF `Application.OnStartup` exception. Nothing was installed (no service, not in `winget list`).
- Workaround: `scripts/install-sqlserver.ps1` downloads the same bootstrapper (SHA256-checked) and runs a quiet command-line install (engine only, mixed mode, TCP on). Must be run from an elevated PowerShell. Not yet run.
- Screenshot (`Desktop\Untitled.png`) showed the real error: "This version of the installer is no longer supported". The SQL Server 2022 Developer bootstrapper (winget and the Microsoft link serve the same file, v16.2211.5693.3) has expired, so the earlier WPF crash was this.
- Switched to SQL Server 2025 Developer (winget `Microsoft.SQLServer.2025.Developer`, bootstrapper `SQL2025-SSEI-StdDev.exe`). `scripts/install-sqlserver.ps1` updated (new URL and SHA256). Not yet run. `/EDITION=Developer` flag is unverified for this bootstrapper.
- Ran `install-sqlserver.ps1` elevated: it returned silently and no `MSSQLSERVER` service exists. Re-ran the 2025 bootstrapper with `/Action=Download /Quiet`: exit code -1, no output, no media. The 2025 bootstrapper (release 2025-12-18, winget-pinned) is probably also expired, since the 2022 one gave "no longer supported".
- Next: user downloads a fresh Developer bootstrapper from Microsoft's SQL Server downloads page, uses "Download media" (ISO), then silent `setup.exe` from the extracted media.

### 2026-12-04: SQL Server installed
- User installed SQL Server 2025 Standard Developer (17.0.1000.7 RTM) with the GUI Basic installer. Default instance `MSSQLSERVER`, admin `ROGDUO\Markus`, features: SQLENGINE, media in `C:\SQL2025\StdDev_ENU`.
- Verified: service `MSSQLSERVER` Running, Automatic. Port 1433 NOT listening (TCP off by default), `sqlcmd` not installed, ODBC 18 not installed.
- Wrote `scripts/configure-sqlserver.ps1` (elevated): installs ODBC 18 and sqlcmd, enables TCP 1433 and mixed mode via registry, restarts the service, creates `laravel_user`. Not yet run. The earlier `install-sqlserver.ps1` is obsolete.

### 2026-12-04: SQL Server configured
- `configure-sqlserver.ps1` ran: ODBC Driver 18 installed, `sqlcmd` at `C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE` (not on PATH for this shell), TCP 1433 open, mixed mode on (`LoginMode=2`).
- Verified: `sqlcmd -S 127.0.0.1,1433 -U laravel_user -C` connects to SQL Server 2025 RTM 17.0.1000.7. The `laravel_user` password is set by Mark and goes in `.env` only (never in this file).
- Mark confirmed this is a pure test environment: AdventureWorks only, no business systems.
- `laravel_user` currently has no database access beyond login. Needs a database user and roles once AdventureWorks is restored.
- Still open: AdventureWorks `.bak` location (Desktop folder), PHP sqlsrv DLLs for PHP 8.5, Laravel scaffold (previous attempt was declined).

## Teardown (Mark will delete everything after the test)

- Delete `C:\xampp\htdocs\sqlsrv-lab`.
- Uninstall SQL Server 2025 (Settings > Apps); delete `C:\SQL2025` and leftover data under `C:\Program Files\Microsoft SQL Server`. This removes `laravel_user`.
- Uninstall ODBC Driver 18 and Sqlcmd (installed via winget).
- If added later: PHP sqlsrv DLLs in `C:\xampp\php\ext` and their `extension=` lines in `php.ini`.
- Temp files: `%TEMP%\sqlsetup`, `%TEMP%\ssei-test.exe`, `%TEMP%\msphpsql513`, `%TEMP%\msphpsql514`.
- Databases to drop with SQL Server: `AdventureWorksLT`, `AdventureWorksLT_Test`, `AdventureWorks`. Backups in `C:\SQL2025ackup` (about 210 MB).
- Inside the project (go with the folder): `tools\k6\k6.exe`, `load\`, `packages\sqlsrv-connector\`, `storage\logspache\`. The private Apache instance is stopped (no service installed, nothing in XAMPP's config); if it is running, `taskkill /IM httpd.exe /F`.
- Logins created in SQL Server: `laravel_user`, `laravel_ro`. App accounts live in `database/database.sqlite`.

### 2026-12-04: Phase 2 scaffold
- `composer create-project laravel/laravel "^13.0"` built in `%TEMP%\lv13`, then copied into `sqlsrv-lab` (the folder already held `summary.md` and `scripts`). Laravel Framework 13.45.0.
- Livewire 12 does not exist: latest is v4.4.x (versions go 3.x, then 4.x). Installed `livewire/livewire` ^4.4 instead. Confirm with Mark if a specific older version was intended.
- Installed `spatie/laravel-permission` ^8.5.
- Default scaffold `.env` uses SQLite and its migrations ran against it. Still to do: switch `.env` to `sqlsrv`, install PHP sqlsrv DLLs, publish Spatie migrations.

### 2026-12-04: PHP driver check
- Microsoft Drivers for PHP v5.14.0 (released 2026-11-20) ships PHP 8.5 x64 thread-safe DLLs: `php_sqlsrv_85_ts_x64.dll` and `php_pdo_sqlsrv_85_ts_x64.dll`. Downloaded and extracted to `%TEMP%\msphpsql514\x\Windows` (no changes to PHP yet).
- Pending Mark's approval: copy both DLLs to `C:\xampp\php\ext` (as `php_sqlsrv.dll`-style names kept), add `extension=` lines to `C:\xampp\php\php.ini`, restart Apache. Then verify with `php -m | grep -i sqlsrv`.

### 2026-12-04: PHP drivers and Laravel connection
- Microsoft Drivers for PHP v5.14.0 failed to load: `php_sqlsrv_85_ts_x64.dll` imports `_femalloc`, `_safe_ferealloc` and `zend_hash_index_fupdate`, which XAMPP's `php8ts.dll` 8.5.8 does not export ("procedure could not be found"). Reverted `php.ini` from backup and removed the DLLs.
- v5.13.3 imports all resolve against 8.5.8. Installed its two DLLs (`php_sqlsrv_85_ts_x64.dll`, `php_pdo_sqlsrv_85_ts_x64.dll`) in `C:\xampp\php\ext`, added both `extension=` lines (under a `; sqlsrv-lab` comment) to `C:\xampp\php\php.ini`. Backup at `C:\xampp\php\php.ini.bak`. `php -m` shows `sqlsrv` and `pdo_sqlsrv`. Apache not restarted yet (only the CLI was checked).
- Design change: kept SQLite as the default app connection (sessions, cache, queue, Spatie tables) and added a second connection `adventureworks` in `config/database.php`, driven by `AW_DB_*` values in `.env` (password lives only there). `TrustServerCertificate` is on.
- Verified: `DB::connection('adventureworks')` returns `laravel_user` via tinker. Database is `master` until AdventureWorksLT is restored.

### 2026-12-04: AdventureWorksLT restored
- Source: `AdventureWorksLT2022.bak` (8 MB) from the `adventureworks` release of `microsoft/sql-server-samples` on GitHub. Saved to `C:\SQL2025\backup`. Other bak files in that release: `AdventureWorks2022.bak` (200 MB), `AdventureWorks2025.bak` (48 MB), `AdventureWorksLT2025.bak` (2 MB).
- Granted `NT SERVICE\MSSQLSERVER` read on `C:\SQL2025\backup` (the service could not open the file otherwise, OS error 5).
- Restored as database `AdventureWorksLT` (files in `C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\DATA`), upgraded from version 957 to 998.
- `laravel_user` is a user in `AdventureWorksLT` with `db_datareader` and `db_datawriter`. `.env` `AW_DB_DATABASE=AdventureWorksLT`.
- Verified: `DB::connection('adventureworks')->table('SalesLT.Product')->count()` returns 295.
- Note: the earlier "Desktop folder with AdventureWorks" did not exist; the database came from GitHub.
- Not done yet: Apache restart to pick up the sqlsrv DLLs for web requests. PHP uses ODBC Driver 17 by default here (18 is installed).

### 2026-12-04: Phase 4 connector layer and CRUD UI
Layout of the code (all under `app/` unless noted):
- `Models/AdventureWorks/`: `AdventureWorksModel` base (connection `adventureworks`, `ModifiedDate` as `updated_at`, no `created_at`), plus `Product`, `ProductCategory`, `Customer`, `SalesOrderHeader`, `SalesOrderDetail`, each mapped to `SalesLT.*`. Hidden: `ThumbNailPhoto`, `PasswordHash`, `PasswordSalt`. Money columns cast to `decimal:2`.
- `Repositories/`: `EloquentRepository` (search over a column list, whitelisted sorting, always-ordered paging, find/create/update/delete) and `ProductRepository`, `CategoryRepository`, `CustomerRepository`, `OrderRepository`. `CustomerRepository::create` fills the NOT NULL `PasswordHash` and `PasswordSalt` columns with `n/a`.
- `Services/AdventureWorksConnector`: health check (database name, server version, latency) for the nav bar.
- `Livewire/Concerns/Crud` trait shared by `Products`, `Categories`, `Customers` components: search, sort, paging, create/edit form, delete with confirm, and plain-English messages for FK, unique and other SQL errors. `Orders` is read-only with an order-lines panel.
- Views: `resources/views/layouts/app.blade.php` (plain hand-written CSS, no Vite/npm build), `livewire/*`, `partials/`. Routes in `routes/web.php`: `/products`, `/categories`, `/customers`, `/orders` (`/` redirects to products).
- Livewire 4 note: the default full-page layout is `layouts::app`, i.e. `resources/views/layouts/app.blade.php`.

Verification (Livewire component tests run through tinker against the live `AdventureWorksLT`, test rows deleted afterwards; identity values 1000, 42 and 30119 were consumed):
- All four pages return 200 and show 15 rows per page. Nav bar shows SQL Server 17.0.1000.7, 1 ms.
- Product: empty form gives 4 required-field errors; create, edit (25.50) and delete work; duplicate `ProductNumber` is caught by validation; deleting a product used by an order is refused with "Cannot delete: other records (for example orders) still reference this one."
- Category create (with parent) and delete work. Customer create and delete work. Search and sort toggle work.

Bug found and fixed: sorting by the primary key emitted `ORDER BY [ProductID], [ProductID]`, which SQL Server rejects. The tie-breaker is now skipped when it equals the sort column.

How to open it: from `C:\xampp\htdocs\sqlsrv-lab` run `php artisan serve`, then browse to `http://127.0.0.1:8000`. (Apache would need a virtual host or `/sqlsrv-lab/public` and a restart to load the sqlsrv DLLs; not set up.)

Not tested yet (belongs to Phases 5 to 7): connection loss and retry, transactions, stored procedures, `uniqueidentifier` and `datetime2` casting, read-only user, load.

### 2026-12-04: Phase 5 edge cases
Re-run everything any time with `php artisan lab:edge-cases` (optionally `--filter=text`). It prints PASS/FAIL plus the evidence for 25 checks and cleans up after itself. Phase 6 should turn these into Pest tests against a separate database copy.

SQL Server changes made for this phase (script `scripts/phase5-setup.sql`, run as the Windows admin; safe to re-run):
- Schema `lab` in `AdventureWorksLT` with table `lab.EdgeCases` (int identity, uniqueidentifier, datetime, datetime2(7), decimal(18,4), bigint, bit, nvarchar) and procedures `lab.GetProductsByPrice`, `lab.CountProductsInCategory` (OUTPUT param and RETURN 7), `lab.MultiResult` (two result sets).
- `laravel_user` granted SELECT/INSERT/UPDATE/DELETE and EXECUTE on schema `lab` only (still no DDL rights).
- New login and user `laravel_ro` with `db_datareader` only. Password generated, stored only in `.env` (`AW_RO_DB_*`). Second Laravel connection `adventureworks_ro` in `config/database.php`.
- Teardown: all of this disappears with the SQL Server uninstall.

Code added or changed:
- `app/Services/AdventureWorksConnector`: `run()` retry wrapper (exponential back-off, only for connection-type errors, never inside a transaction), `health()`, `procedure()`, `procedureSets()` (multiple result sets), `procedureWithOutput()` (OUTPUT and RETURN), procedure-name whitelist, `on($connection)`.
- `app/Console/Commands/LabEdgeCases.php`, `app/Models/AdventureWorks/EdgeCase.php`.
- `EloquentRepository`: search now escapes `%`, `_`, `[` and `\` (T-SQL LIKE) so user input is literal.
- `Crud` trait: if SQL Server is unreachable the page shows an empty table and a message instead of a 500; new plain messages for "permission denied" and "value too long".
- `config/database.php`: `login_timeout` 5 s on both connections.

Findings (what SQL Server and the PHP driver actually do):
1. Paging: Laravel emits `TOP n` for page 1 and `OFFSET .. FETCH NEXT` for later pages. SQL Server requires ORDER BY for OFFSET: Laravel adds `ORDER BY (SELECT 0)` if none is set, but that order is arbitrary. Always order by a unique column; the repository adds the primary key as tie-breaker (verified: 295 rows across pages, no repeats or gaps when sorting by the non-unique `Color`). Sorting by the key twice (`ORDER BY ProductID, ProductID`) is an error (fixed in Phase 4). `->count()` on a query that already has an offset returns 0; use `get()->count()`.
2. LIKE: `%`, `_` and `[...]` are wildcards in T-SQL. Unescaped, searching `%` matches every product. Fixed with `ESCAPE '\'`. Database collation is `SQL_Latin1_General_CP1_CI_AS`, so search is case-insensitive.
3. `uniqueidentifier`: the driver returns UPPERCASE strings. Filtering by lower- or upper-case text both work. Compare GUIDs case-insensitively in PHP. Defaults (`NEWID()`) work on insert.
4. Dates: Laravel formats dates as `Y-m-d H:i:s.v` (milliseconds). Through Eloquent a `datetime2(7)` column keeps only milliseconds. A 6-digit fraction survives only when passed as an explicit string to `datetime2`. The same string into a `datetime` column is REJECTED by SQL Server (conversion error). `datetime` rounds to .000/.003/.007.
5. Types: the driver returns every number and bit as a PHP string (`decimal`, `bigint`, `int`, `bit`). Decimal and bigint (9223372036854775807) round-trip exactly as strings. Cast in PHP. `insertGetId` returns an int. Unicode (CJK, accents, emoji) round-trips; NULL and empty string stay distinct. Over-length values are rejected with "String or binary data would be truncated" and leave no row.
6. Transactions: rollback on exception works, commit persists, nested `DB::transaction` uses `SAVE TRANSACTION` so only the inner part rolls back. Real deadlock retry (`DB::transaction($fn, 3)`) is NOT tested: it needs two concurrent sessions.
7. Stored procedures: parameters, OUTPUT parameter plus RETURN code, and multiple result sets all work (multi-set needs raw PDO `nextRowset()`). Procedure names are whitelisted against injection.
8. Permissions: `laravel_ro` can SELECT; INSERT, UPDATE, DELETE and EXEC all fail with "permission was denied" and no data changed.
9. Failures:
   - Closed port: ODBC Driver 17 retried the connection internally and `health()` took about 15.7 s before `login_timeout` was set; with `login_timeout=3` it returns in about 3.8 s. Error text contains "TCP Provider", which the wrapper classes as transient.
   - Wrong password: "Login failed" is not transient (no retry; avoids account lockout).
   - Session killed (`KILL <spid>` by the admin): Laravel reconnects on its own and the next query succeeds in about 90 ms (session temp table gone, proving a new session). The wrapper's own retry is a second line of defence.
   - Session killed inside a transaction: the next statement throws, the transaction level stays 1 until `rollBack()`, and `rollBack()` and `reconnect()` themselves raise "connection forcibly closed" once; afterwards the connection works and the uncommitted rows are gone. The caller must restart the whole unit of work.
   - UI with SQL Server unreachable: pages render an empty table and the message "Cannot read from SQL Server right now".

Not covered: real deadlocks, long-running query timeouts (`SQLSRV_ATTR_QUERY_TIMEOUT`), `ConnectRetryCount` tuning (Laravel does not expose it), `encrypt` with a real certificate, ODBC 18 vs 17 differences (PHP currently loads Driver 17).

### 2026-12-04: Phase 6 QA
Run: `php artisan test` (or `composer test`). 108 tests, 363 assertions, about 23 s, all passing. PHPUnit 12 (already in the scaffold) is used instead of Pest.

Separate database:
- `AdventureWorksLT_Test` is restored from the same `.bak` and seeded by `scripts/reset-testdb.sql`. Rebuild at any time with `composer test:reset` (or `sqlcmd -S localhost -E -C -b -I -i scripts\reset-testdb.sql`, run as the Windows admin; `-I` is required or the seed INSERTs fail on QUOTED_IDENTIFIER). It kicks other sessions off, restores with REPLACE, re-creates `laravel_user` (read/write), `laravel_ro` (read) and the `lab` objects, then seeds.
- `phpunit.xml` forces `AW_DB_DATABASE=AdventureWorksLT_Test`. `tests/TestCase::setUpTraits()` throws before any connection opens if either test connection points anywhere else, so the suite cannot touch the demo database. Checked after the suite: demo DB still has 295 products and no EDGE, QA or lab rows; test DB still has 306 products and no leftovers.
- `scripts/phase5-setup.sql` now takes the database name as sqlcmd variable `DB` (`-v DB=AdventureWorksLT`).

Seeded edge cases (QA database only; product numbers `EDGE-001` to `EDGE-011`, 3 `EDGE` categories, 2 `EDGE` customers): name with `%`, `_`, `[ ]`, apostrophe, backslash, CJK plus accent plus emoji, a 50-character name, NULL colour and size, zero price, a 999,999,999.99 price, a discontinued product, an uncategorised product, a parent and child category, an empty category, a customer with all optional fields NULL, a customer with every field at maximum length.

Isolation: `tests/AdventureWorksTestCase` wraps each test in a transaction on the `adventureworks` connection and rolls it back (Laravel `DatabaseTransactions`), so the seed never changes. Identity counters still advance. `FailureAndRetryTest` is the one non-transactional class (it kills sessions on purpose) and empties `lab.EdgeCases` afterwards.

Test files (`tests/`):
- `Unit/ConnectorTest`: transient-error classification (8 messages) and rejection of unsafe procedure names (7 names). No database needed.
- `Feature/AdventureWorks/ConnectionTest`: connects as `laravel_user` to the QA database, health, seed present, drivers loaded.
- `ProductRepositoryTest`: literal search for each special character, bare wildcards do not match everything, case-insensitivity, every row seen exactly once when paging through four tied sort columns, unknown sort and direction fall back safely, NULL sorts first, category filter, boundary values, blob column never serialised.
- `LivewireCrudTest`: every page renders and `/` redirects; products (11 validation cases, create, edit, blank to NULL, delete, max lengths, missing record, FK refusal); categories (rules, parent, self-parent refused, delete refused with products, delete empty); customers (rules, unicode, create, edit, delete, FK refusal, NULL and max-length rows); orders (open and close detail panel, search); paging and sorting state.
- `DataTypesTest`: GUID case and braces, invalid GUID, datetime vs datetime2 precision, datetime range limits, rounding to 3 ms steps, decimal and bigint exactness, decimal overflow, unicode, NULL vs empty, ANSI trailing-space comparison, truncation, identity as int.
- `TransactionAndProcedureTest`: rollback, commit, nested savepoint, SQL error rolls back earlier statements, atomic multi-table update, procedures (parameters, session visibility, OUTPUT and RETURN, multiple result sets, missing procedure, wrong arity, injection attempt refused by type conversion).
- `PermissionAndQueryLogTest`: read-only login reads; INSERT, UPDATE, DELETE, EXEC, CREATE TABLE and TRUNCATE all denied; the page shows "does not have permission"; the query logger records connection and timing and writes the file; products page uses at most 5 queries; query count is the same for 5 or 100 rows (no N+1); search text is always a bound parameter; no statement during a page load takes over 1.5 s.
- `FailureAndRetryTest`: closed port, wrong password (not retried), unknown database, unknown host, UI degrades with SQL Server down, retry back-off timing, gives up and rethrows the original error, SQL errors and in-transaction errors never retried; group `kill` (3 tests, run alone with `--group=kill`; they use `sqlcmd` with the Windows admin login and skip themselves if it is missing): session killed between requests recovers, session killed mid-transaction loses the work and raises, a transaction that lost its session is not replayed.

Query logging: `QUERY_LOG=true` (set in `phpunit.xml`; off by default in `.env`) registers `App\Support\QueryLog` (`DB::listen`), which writes every statement with connection, milliseconds and bindings to `storage/logs/query.log` (WARNING level for statements over `QUERY_LOG_SLOW_MS`, 250 ms by default, 1000 ms under test) and keeps an in-memory copy for tests. The log grows fast (about 0.23 MB per suite run); empty it with `: > storage/logs/query.log`. Bindings are logged in clear text: fine for this lab, never for real data.

Mutation check (to prove the tests can fail): removing the LIKE escaping makes 7 tests fail; removing the paging tie-breaker makes 1 fail. Both changes were reverted and the suite is green again.

Bugs the QA phase found and fixed:
- The Orders page returned HTTP 500 when SQL Server was unreachable (Products, Categories and Customers already degraded). It now shows an empty table and the same message.
- Test-only: bare-wildcard assertions needed the seeded data to prove anything; an injection attempt through a procedure parameter is stopped by type conversion (money), not by quoting.

Known gaps: no real deadlock test (needs two concurrent sessions), no browser-level tests (clicks, wire:confirm dialogs), Livewire tests call component methods directly. Phase 7 (load) will also show how the page behaves with many concurrent sessions.

### 2026-12-04: Phase 7 started (full AdventureWorks)
- Downloaded `AdventureWorks2022.bak` (200 MB) to `C:\SQL2025\backup` and restored it as database `AdventureWorks` with `scripts/restore-fulldb.sql`. Rows: 31,465 orders, 121,317 order lines, 19,972 people, 504 products, 113,443 transaction-history rows.
- `laravel_user` and `laravel_ro` have `db_datareader` there; `laravel_user` can write only in new schema `lab` (table `lab.LoadWrites` for write-load tests).
- k6 v2.4.0 downloaded as a portable exe to `tools/k6/k6.exe` (winget/MSI needs admin). Apache Bench is `C:\xampp\apache\bin\ab.exe`. Machine: Ryzen 9 6900HX, 16 threads, 31 GB RAM.
- Code for Phase 7: `connection adventureworks_full`; `app/Repositories/Full/FullRepository`; stateless JSON endpoints in `routes/api.php` (`/api/full/health|orders|orders/{id}|people|report/sales-by-month|report/top-products|slow|writes`, controller `Api/FullController`); Livewire page `/full/orders` (31k orders); k6 scenario `load/endpoint.js` and driver `load/sweep.sh`; private Apache instance `scripts/httpd-lab.conf` on `http://127.0.0.1:8081` (64 threads, own logs in `storage/logs/apache/`, XAMPP's own config untouched; start with `C:\xampp\apache\bin\httpd.exe -f C:\xampp\htdocs\sqlsrv-lab\scripts\httpd-lab.conf`). `.env` for load runs: `APP_DEBUG=false`, `SESSION_DRIVER=file`, `CACHE_STORE=file` (SQLite sessions would be the bottleneck, not SQL Server).
- FIRST FINDING (important): with no Laravel caches, 16 concurrent users on `/api/full/health` gave 248 req/s with 16% errors (64 users: 214 req/s, 21% errors). Errors in `laravel.log`: "Login failed for user 'laravel_user'" (459 times), "login is from an untrusted domain and cannot be used with Integrated authentication" (empty username), "SSL Provider: certificate chain not trusted" (TrustServerCertificate missing) and "Too few arguments to Manager::createDriver" (fatal). The connection settings were intermittently empty: `.env` is re-read on every request and Apache mod_php on Windows is multi-threaded (ZTS), so concurrent requests race on environment loading. After `php artisan config:cache route:cache view:cache` the same test gave 1,196 req/s at 16 users and 1,422 req/s at 64 users with 0% errors. Rule for this stack: always `config:cache` when serving through threaded Apache. Side effect: `php artisan test` must run after `php artisan config:clear` (a cached config would ignore `phpunit.xml`; the safety guard in `tests/TestCase` would stop the run, which is what it is for). Raw numbers of the aborted run: `load/results/_aborted/`.
- Phase 8 started while the Phase 7 sweep (`load/sweep.sh base`, 14 endpoints x 1/16/64 users) is still running. Order of work: (1) build the package in `packages/sqlsrv-connector/` as new files only, which cannot disturb the running Apache instance; (2) when the sweep ends, write up Phase 7; (3) only then wire the package into the app (composer path repository, app classes become thin subclasses), re-run the tests.

### 2026-12-04: Phase 9 chosen (not in the original plan)
- Mark asked for "phase 9"; the plan ended at 8, so I asked and Mark chose: Spatie roles and permissions (login, roles viewer/editor/admin, permission checks on the CRUD pages). Plan row added to the status table.
- Constraint: the Phase 7 sweep is still running against Apache with cached config and routes, so this phase is coded first and its tests run only after the sweep ends (the test run would load SQL Server and distort the load numbers).
- Phase 9 code written (tests not yet run, sweep still active): Spatie migration published and applied to the SQLite app database (permission tables are in SQLite, not SQL Server); `User` uses `HasRoles`; `Gate::before` lets role `Super Admin` pass every check; seeders `RolesAndPermissionsSeeder` (14 permissions: view/create/edit/delete for products, categories, customers; `orders.view`; `fullorders.view`; roles viewer = 5 view permissions, editor = 11 (no delete), admin = 14, Super Admin = all via Gate) and `LabUsersSeeder` (Super Admin account for Mark plus viewer@/editor@/admin@lab.test). All passwords and the Super Admin email come from `.env` (`LAB_SUPERADMIN_EMAIL`, `LAB_SUPERADMIN_PASSWORD`, `LAB_USER_PASSWORD`) through `config/lab.php`; none are written in this file. Seeded and verified: owner login validates; viewer 5, editor 11, admin 14 permissions.
- Enforcement: routes need `auth` plus `can:<entity>.view`; login page (Livewire, 5 tries per minute per email and IP, session regenerated) and POST logout; the `Crud` trait re-checks `create`, `edit` and `delete` inside every Livewire action and `view` on render (hiding buttons is only cosmetic); `@can` hides buttons; nav shows only permitted pages, user name and role. API load endpoints stay stateless and public (lab only).
- Test infrastructure changed: `AdventureWorksTestCase` now uses RefreshDatabase (in-memory SQLite) with its own SQL Server transaction and signs in as an `admin` user; `phpunit.xml` carries throw-away test credentials; new `tests/Feature/PermissionsTest.php`.
- Handy trick while the live Apache has cached config and routes: prefix artisan commands with `APP_CONFIG_CACHE=C:/nonexistent/config.php APP_ROUTES_CACHE=C:/nonexistent/routes.php` to bypass the caches without clearing them.

### 2026-12-04: Phase 7 results (pressure testing, full AdventureWorks)
Setup: private Apache on 127.0.0.1:8081 (64 threads, `scripts/httpd-lab.conf`), k6 2.4.0, `config:cache route:cache view:cache`. Constant users, 15 s per step. Data: 31,465 orders, 121,317 lines, 19,972 people.

| Endpoint | 1 user | 16 users | 64 users (req/s) |
|---|---|---|---|
| health | 138 | 1199 | 1311 |
| orders page 1 (with COUNT) | 48 | 404 | 423 |
| orders simple paginate | 54 | 457 | 461 |
| orders deep page 1500 | 42 | 348 | 364 |
| order search | 33 | 264 | 284 |
| order detail | 119 | 1083 | 1268 |
| people prefix search | 123 | 1089 | 1269 |
| people contains (scan) | 68 | 584 | 562 |
| top products report | 19 | 140 | 154 |
| sales by month report | 9.3 | 67 | 73 (avg 862 ms) |
| same report, cached | 145 | 1152 | 1470 |
| write (insert into `lab.LoadWrites`) | 116 | 1055 | 1065 |
| health through retry wrapper | 139 | 1166 | 1398 |

- 0% failed requests in every step. Throughput plateaus once users exceed the CPU/SQL capacity; extra users only add latency.
- Heavy reports are the bottleneck (about 70 req/s). Caching the report gave about 20 times the throughput.
- Write test: 33,568 requests plus about 199 rows from an earlier 3-second smoke test, about 33,768 rows in `lab.LoadWrites` (approximate; counted from the table, not the log).
- ODBC pooling: idle `laravel_user` sessions peaked at about 253 and 87 stayed idle afterwards. Harmless but visible in `sys.dm_exec_sessions`.
- Important finding: without `config:cache` the threaded Apache run gave 16 to 21% errors ("Login failed", empty username, SSL chain, `createDriver` fatal) at about 250 req/s. With `config:cache route:cache view:cache`: 0% errors, 1,200 to 1,400 req/s. Aborted run data is in `load/results/_aborted/`.
- Livewire journey (sign in once, then page, search, sort, next page; viewer account, 30 s): `/full/orders` 16 users 236 req/s (page 65 ms, search 96, sort 53, next 52, 0% failed); 64 users 236 req/s (saturated; page 261, search 400, sort 201, next 194). `/products` 16 users 384 req/s; 64 users 367 req/s (page 201, search 120). Login takes about 250 to 640 ms (bcrypt).
- Chaos (KILL every `laravel_user` session each second, 16 users, 20 s): plain health 0.43% failed; with the retry wrapper 0.03% failed (about 14 times fewer errors), same throughput (about 710 req/s).
- Not tested: real deadlocks, the `slow` endpoint (connection exhaustion), query timeouts, ODBC 18 vs 17, browser-level tests, ConnectRetryCount tuning.
- How to run: start Apache with the command in the file list above, `bash load/sweep.sh` for the sweep, `tools/k6/k6.exe run load/livewire.js` for the journey. Results land in `load/results/`.
- State at the end: Apache stopped, caches cleared. `.env` still has `APP_DEBUG=false`, `SESSION_DRIVER=file`, `CACHE_STORE=file` (changed for load tests).

### 2026-12-04: Phase 8 done (local package)
- `packages/sqlsrv-connector` (`lab/sqlsrv-connector`, namespace `Lab\SqlsrvConnector`) is now installed through a Composer path repository (`lab/sqlsrv-connector: *@dev`).
- Contents: `Connector` (run, health, isTransient, procedure, procedureSets, procedureWithOutput, on), `Like`, `ErrorMessages`, `QueryLog`, `Repositories\EloquentRepository`, service provider, `config/sqlsrv-connector.php`, README.
- App side: `AdventureWorksConnector` is a thin subclass; repositories import the package `EloquentRepository`; the app copies of `EloquentRepository` and `Support\QueryLog` were deleted; `config/lab.php` lost the query-log keys (env `QUERY_LOG` and `QUERY_LOG_SLOW_MS` are read by the package).
- 13 package unit tests pass on their own (`packages/sqlsrv-connector/phpunit.xml`).

### 2026-12-04: Phase 9 done (roles and permissions)
- Login: Livewire page at `/login`, rate limited (5 per minute per email and IP), session regenerated. The Super Admin account is created from `.env` (`LAB_SUPERADMIN_EMAIL`, `LAB_SUPERADMIN_PASSWORD`); credentials live only there.
- Roles: viewer (5 view permissions), editor (11, no delete), admin (14), Super Admin (everything via `Gate::before`). Seeded test users viewer@, editor@, admin@lab.test use `LAB_USER_PASSWORD`.
- Enforcement is server-side: route middleware `can:<entity>.view` plus an authorization check in every Livewire create, edit, save and delete action. Hiding buttons (`@can`) is cosmetic only.
- Tests: `PermissionsTest` and `PermissionAndQueryLogTest` added; the QA base class signs in as `admin` and uses an in-memory SQLite app DB. Whole suite: 137 tests, 511 assertions, about 33 s, all passing.
- Mutation checks: removing LIKE escaping failed 7 tests, removing the paging tie-breaker failed 1, removing the server-side delete check failed 6.
- Run the app: `php artisan serve`, open `/login`, sign in with the Super Admin account from `.env`.

### 2026-12-04: Query Lab page (`/lab`)
- Requested by Mark: a place to see query speed per dimension. New page `/lab` (nav "Query Lab"): dropdown of 28 fixed queries grouped by dimension (basics, paging, search, joins and reports, data types, edge cases and failures, rolled-back writes), "Run once" or "Run 10 times" (first, min, median, p95, max, average).
- Collapsible performance panel above the result table: total ms, SQL ms, rows, statements, logical reads (delta of `sys.dm_exec_sessions`), server CPU, PHP memory, connection attempts, plus the SQL and bindings. A second collapsible shows the Phase 7 load-test table.
- No user-typed SQL; catalog is `app/Lab/QueryCatalog.php`. Writes always run in a transaction that is rolled back. Runs through the retry wrapper.
- New permission `lab.view` (admin and Super Admin only; permissions now 15). Tests: `tests/Feature/QueryLabTest.php` runs every catalog query. Suite: 139 tests.
- Findings from it: keyset paging reads 3 pages vs 655 for OFFSET 30,000 (0.3 ms vs 3 ms); `COUNT(*)` of 31k orders reads about 96 pages; the first query on a new connection includes login time.
- Gotcha: `layouts/app.blade.php` and the seeder are cp1252-encoded; edit them with latin-1 in scripts.

### 2026-12-04: Query Lab group 8, timeouts and deadlocks
- Six more queries (34 total): query timeout (`PDO::SQLSRV_ATTR_QUERY_TIMEOUT` 1 s on a 3 s WAITFOR, "Query timeout expired"), lock timeout (error 1222 after 500 ms), reader vs writer (default, READCOMMITTEDLOCK, NOLOCK, READPAST), real deadlock (error 1205), deadlock with whole-transaction retry (attempt 1 victim, attempt 2 commits), connect timeout (unreachable 10.255.255.1, 2 s login timeout, 2 attempts, about 4.4 s).
- Code: `app/Lab/Scenarios.php`, helper command `app/Console/Commands/LabPartner.php` (the second session of the deadlock; started with proc_open by the page), scratch table `lab.DeadlockDemo` created by `scripts/lab-scratch.sql` (laravel_user cannot CREATE TABLE; run with sqlcmd at `C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\sqlcmd.exe`).
- Findings: `Connection::statement('SET LOCK_TIMEOUT ...')` has NO effect (the driver prepares it, so it runs in a nested batch and reverts); use `getPdo()->exec()` for session-level SET options. A first run hung for 2 minutes because of this.
- The AdventureWorks database has READ_COMMITTED_SNAPSHOT ON, so plain reads are not blocked by writers; READCOMMITTEDLOCK shows the classic blocking.
- The connector's retry wrapper does not retry deadlocks (error 1205): the transaction is lost, so the whole transaction must be re-run by the caller. The demo shows that pattern.
- Scenario queries cannot be run 10 times (slow and stateful). Suite: 139 tests, 571 assertions, about 52 s.

- Timing breakdown chart added to the Query Lab performance panel: one stacked bar per run (SQL Server time vs other: PHP, connect, fetch, other sessions, waiting), common scale. Failed runs show no chart. Test: `test_timing_breakdown_has_one_bar_per_run`.

### 2026-12-04: Slow-query log view on `/lab`
- Package: new `SlowQueryStore` (`packages/sqlsrv-connector/src/SlowQueryStore.php`) writes statements at or above `SLOW_QUERY_MS` as JSON lines to `storage/logs/slow-queries.jsonl` (time, connection, ms, SQL, bindings, request path); trimmed to the newest half past `SLOW_QUERY_MAX_KB` (1 MB). Config block `slow_log` in `config/sqlsrv-connector.php`; env `SLOW_QUERY_LOG`, `SLOW_QUERY_MS`, `SLOW_QUERY_FILE`. Bindings are stored in clear text (lab data only).
- `.env`: `SLOW_QUERY_LOG=true`, `SLOW_QUERY_MS=20`. `phpunit.xml` forces it off so the suite does not write to the real log.
- UI: collapsible "Slow-query log" panel on `/lab` (component `App\Livewire\Lab\SlowLog`): last 50 newest first, "show at least" filter (all, 50, 100, 250 ms, 1 s), Refresh, Clear, expandable SQL and bindings. It refreshes itself after each query run on the page. Needs `lab.view`.
- Tests: `tests/Feature/SlowQueryLogTest.php` (ordering and filter, trimming, a real 1 s statement logged and shown, viewer forbidden). Suite: 144 tests, 591 assertions.
- Teardown: delete `storage/logs/slow-queries.jsonl` with the project.

### 2026-12-04: Query plan view on `/lab`
- Two new buttons beside Run: **Estimated plan** (compiles, does not run) and **Actual plan** (runs once; writes are rolled back; adds real row counts). Collapsible "Query plan" panel: indented operator tree (operator, object, estimated rows, actual rows, share of cost bar), scans in orange, warnings (missing index, implicit conversion, spill, no join predicate), plain-language "What it means" list, raw plan XML.
- Code: `app/Lab/PlanViewer.php`, `Playground::showPlan()`. Multi-session demos show "no single plan"; compile errors are shown as errors.
- Gotchas found: with `SET SHOWPLAN_XML ON`, pdo_sqlsrv returns no result set at all, and parameterised statements return nothing in either driver. The estimated plan therefore uses the native `sqlsrv` extension on its own connection with bindings written into the SQL as literals (catalog queries only, never user SQL). The actual plan works through PDO (`SET STATISTICS XML ON`, then `nextRowset()` to reach the plan).
- Estimated plans use literals, so they can differ from the parameterised actual plan (example: `LIKE '%mit%'` estimates an Index Scan, the real parameterised run seeks).
- Permission: `GRANT SHOWPLAN TO laravel_user` in AdventureWorks, AdventureWorksLT and AdventureWorksLT_Test (`scripts/lab-scratch.sql`; also added to `scripts/reset-testdb.sql` so a QA DB rebuild keeps it). `laravel_ro` has no SHOWPLAN, so the read-only demo shows a permission error for plans.
- Findings: OFFSET 30,000 shows a Clustered Index Scan reading 30,025 rows; the keyset version shows an Index Seek.
- Tests: 5 new in `QueryLabTest` (estimated does not run, actual row counts, scan vs seek, write rolled back, scenario and error handling). Suite: 149 tests, 605 assertions.

### 2026-12-04: Connection pool view on `/lab`
- New collapsible "Connection pool" panel (`App\Livewire\Lab\Pool`): counts (sessions, running, idle, oldest idle, per login), a table of the lab logins' sessions from `sys.dm_exec_sessions` (this page's own session highlighted), driver and retry settings, optional 3 s auto-refresh. Only the lab's own logins are listed.
- **Pool experiment** button: opens 5 connections, releases, reopens 5, then 5 with `pooling=false`. Measured: round 1 about 92 ms per connect, all 5 sessions stay open on the server after release; round 2 reopened the same 5 sessions in 0.3 ms each (5 of 5 reused); round 3 (pooling off) about 91 ms each and 0 sessions left open.
- PHP cannot list the ODBC pool (it lives in the driver), hence the server-side view. Pools are per PHP process or Apache thread, so idle sessions scale with concurrency (Phase 7 saw about 253 at 64 threads).
- Permission: `GRANT VIEW SERVER STATE TO laravel_user` (server-wide, lab only; in `scripts/lab-scratch.sql`). Without it the panel shows only its own session and says how to fix it. Teardown: remove with the login.
- Tests: `tests/Feature/ConnectionPoolViewTest.php` (3). Suite: 152 tests, 617 assertions.

### 2026-12-04: Missing-index advisor on `/lab`
- New collapsible panel "Missing-index advisor" (`App\Livewire\Lab\IndexAdvisor`, `App\Lab\IndexSuggestion`).
- Part 1: top 15 suggestions from `sys.dm_db_missing_index_*` per database (AdventureWorks, AdventureWorksLT, AdventureWorksLT_Test or all), ranked by cost x impact x uses, with a readable CREATE INDEX statement (equality columns first, then range, INCLUDE; database name dropped). Never executed from this list. "Run a sample workload" runs 4 unindexed queries to populate it. The lab's own order-number search already produces a high-ranked suggestion on `Sales.SalesOrderHeader (SalesOrderNumber)`.
- Part 2: before/after demo on `lab.IndexDemo` (200,000 rows, no index on `customer_id`): Measure, Create the index, Measure again, Drop. Measured: no index = Clustered Index Scan, 1,718 logical reads, about 21 ms; with `IX_IndexDemo_customer (customer_id) INCLUDE (status, amount)` = Index Seek, 3 reads, about 0.5 ms (about 570 times fewer reads). The scan plan's own missing-index request is shown with its estimated 99% impact.
- Findings: trivial plans (`StatementOptmLevel=TRIVIAL`) never carry missing-index suggestions, so the demo query has a GROUP BY to force a full optimization. The plan XML parser now also returns structured `missing_indexes` (used by the plan view too).
- Permissions (in `scripts/lab-scratch.sql`): creates and fills `lab.IndexDemo`; `GRANT ALTER ON SCHEMA::lab TO laravel_user` (lets it create and drop indexes on lab tables only). VIEW SERVER STATE (already granted for the pool view) is what exposes the DMVs. The DMV list resets when SQL Server restarts.
- Tests: `tests/Feature/IndexAdvisorTest.php` (4). Suite: 156 tests, 632 assertions, about 59 s.

### 2026-12-04: Query history on `/lab`
- New collapsible "Query history" panel (`App\Livewire\Lab\History`, model `App\Models\LabRun`, migration `2026_12_04_200000_create_lab_runs_table`, stored in the app SQLite database, not SQL Server). Run `php artisan migrate` after pulling.
- Records every timed run (once or 10 times: median, min, p95, SQL ms, rows, reads), every estimated or actual plan request (plan cost), and failures. Multi-session demos' plan requests are not recorded. A failure that the query is meant to cause counts as ok ("failed as expected").
- Panel: filter by kind (all, timed runs, plans, failures) and by query, change versus the previous successful timed run of the same query (red above +20%, green below -20%), who ran it, Re-run button (selects the query and runs it once, which is recorded too), Clear history. Last 40 shown, newest 500 kept.
- Gotcha: Blade does not treat `@if` glued to a word (`failed@if`) as a directive, which leaves a stray `@endif` and a parse error.
- Tests: `tests/Feature/QueryHistoryTest.php` (4). Suite: 160 tests, 651 assertions, about 63 s.
- Pushed to GitHub on request.

### 2026-12-04: Query comparison view on `/lab`
- New collapsible "Compare two queries" panel (`App\Livewire\Lab\Compare`). Pick query A and B (or one of 7 ready-made pairs), runs each (5, 10 or 20): one warm-up each, then measured runs alternating A, B, A, B so machine noise hits both equally.
- Shows median, fastest, p95, SQL time, logical reads, server CPU, rows and the estimated plan operators (scans flagged), relative-size bars, a plain-language verdict (winner and ratio per measure; under 10% is "about the same"; CPU under 16 ms is treated as equal because the server clock ticks in about 15 ms steps), and every run as small bars in measured order. Both sides are also written to the query history (label ends "(compare)").
- Refactor: the one-run measurement moved out of `Playground` into `App\Lab\QueryRunner::once()`, shared by Playground and Compare. Multi-session demos and queries that fail on purpose are not offered.
- Sample results (5 runs each): OFFSET 30,000 page 4.3 ms and 655 reads vs keyset 0.5 ms and 3 reads (218 times fewer reads); LIKE prefix 0.7 ms and 3 reads vs contains 9.6 ms and 105 reads; page of orders 14 ms and 686 reads vs COUNT(*) 2.8 ms and 57 reads; insert 1 row vs 1,000 rows 0.8 ms vs 12.8 ms.
- Tests: `tests/Feature/QueryCompareTest.php` (5). Suite: 165 tests, 671 assertions, about 69 s. Pushed on request.

### 2026-12-04: "About" page (`/about`): this file inside the app
- New page `/about` with an **About** link in the nav (`App\Livewire\Docs`, view `livewire/docs.blade.php`). It renders `summary.md` live as HTML (GitHub-flavoured Markdown: tables, code), with a sticky contents list built from the headings, the file's last-changed time, and links to the Query Lab and the GitHub repository. Edit `summary.md` and the page updates on reload.
- Permission `docs.view` for every role (viewer, editor, admin, Super Admin), so permissions are now 16 (viewer 6, editor 12, admin 16). Guests go to the login page. Raw HTML and `javascript:` links in the Markdown are stripped. A test fails if the file ever contains the database or Super Admin password, because every signed-in user can read it.
- Tests: `tests/Feature/DocsPageTest.php` (5); `PermissionsTest` counts updated. Pushed on request.

### 2026-12-04: CSV export of query results
- New **Download CSV (N rows)** button on the result table of the Query Lab (`Playground::exportCsv()`, `App\Lab\CsvExport`). It downloads the whole result, not just the 25 rows shown: plain selects are re-run and streamed row by row with a database cursor (capped at 100,000 rows); demos and rolled-back writes export the rows shown. File name `query-lab-<query>-<timestamp>.csv`. No button for empty or failed results. Needs `lab.view`, checked again inside the action.
- Format: UTF-8 with BOM (Excel reads accents and emoji), CRLF line ends, RFC 4180 quoting, NULL as empty, dates with milliseconds.
- Spreadsheet formula injection: cells that start with `=`, `+`, `-`, `@`, tab or CR get a leading apostrophe, unless they are real numbers (so `-12.50` stays a number).
- Gotchas: SQL Server `LEN()` counts UTF-16 units, so an emoji counts as 2. A PHP backslash in a tool-written file was collapsed to one backslash and broke `fputcsv`; the escape argument is now `''` (none), which is also the RFC 4180 behaviour.
- Tests: `tests/Feature/CsvExportTest.php` (7). Suite: 177 tests, 713 assertions, about 71 s. Pushed on request.

### 2026-12-04: Dark mode toggle
- Moon/sun button in the nav on every page, including the login page (`#theme-toggle`). The choice is saved in the browser (`localStorage` key `lab-theme`); with no saved choice the system setting is used and followed live. A script in `<head>` sets the theme before the page paints, so there is no flash.
- The layout CSS now uses variables (`:root` light, `:root[data-theme="dark"]` dark, with `color-scheme` so form controls and scrollbars follow). All colours in the Livewire views were moved to the variables; only the accent blue, the compare-chart orange and the two connection dots stay literal.
- Verified by rendering `/lab` in headless Edge in dark mode (screenshot looked right); the other pages were not looked at. Tests: `tests/Feature/ThemeToggleTest.php` (4) including guards that fail if a view adds a hard-coded light colour or uses an undefined variable. Suite: 181 tests, 733 assertions. Pushed on request.

### 2026-12-04: Users used in load testing and the Spatie accounts (answer to Mark)
- Load tests use virtual users (k6 VUs), not real accounts: 1, 16 and 64 concurrent VUs per step; the maximum was 64, which equals the 64 Apache threads. The Livewire journeys signed in as the `viewer` account once per VU (16 and 64 logins). The `/api/full/*` endpoints are unauthenticated by design.
- App accounts (SQLite): Lab Owner (Super Admin, all checks pass), Lab Viewer (6 permissions), Lab Editor (12), Lab Admin (16).

### 2026-12-04: User management page (`/users`)
- New **Users** page and nav link (`App\Livewire\Users\Index`): searchable list (name, email, role badge, effective permissions, created), New user, Edit, Delete with confirmation, and a read-only "Roles and permissions" matrix (permissions x roles, Super Admin all ticked) that illustrates how Spatie grants access.
- New permissions `users.view`, `users.create`, `users.edit`, `users.delete`: admin and Super Admin only (permissions now 20: viewer 6, editor 12, admin 20). Every action re-checks its permission on the server.
- Guard rails: nobody edits or deletes their own account on this page (lockout); only a Super Admin can edit, delete or grant a Super Admin; the last Super Admin cannot be deleted (defence in depth: the self-delete rule already covers it). Passwords: minimum 8, confirmed, stored hashed (model cast), blank on edit keeps the old one, never shown. Email must be unique. Search escapes `%` and `_` (LIKE with `!` as escape character on SQLite).
- Not done: other users' sessions are not invalidated when their role or password changes; there is no audit log.
- Tests: `tests/Feature/UserManagementTest.php` (10); `PermissionsTest` counts updated. Suite: 191 tests, 785 assertions. Pushed on request.
