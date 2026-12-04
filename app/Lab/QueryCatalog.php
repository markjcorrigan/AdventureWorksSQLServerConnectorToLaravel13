<?php

namespace App\Lab;

/**
 * Fixed list of demo queries for the Query Lab page. Nothing here accepts user-typed SQL.
 * Keys: group, label, note (what it demonstrates), conn (Laravel connection), sql, bindings,
 * write (runs inside a transaction that is always rolled back), error (the failure is the point).
 */
class QueryCatalog
{
    private const FULL = 'adventureworks_full';
    private const DEMO = 'adventureworks';

    public static function all(): array
    {
        $o = 'SELECT h.SalesOrderID, h.SalesOrderNumber, h.OrderDate, h.CustomerID, h.TotalDue FROM Sales.SalesOrderHeader h';

        return [
            // ---- Basics
            'ping' => ['group' => '1. Basics', 'label' => 'Ping: database, version, session', 'conn' => self::DEMO,
                'note' => 'Cheapest possible round trip. This is the floor: anything slower is query cost, not connection cost.',
                'sql' => "SELECT DB_NAME() AS db, @@SPID AS session_id, CAST(SERVERPROPERTY('ProductVersion') AS nvarchar(50)) AS version"],
            'products20' => ['group' => '1. Basics', 'label' => 'Products: first 20 by name (demo DB)', 'conn' => self::DEMO,
                'note' => 'Small table, ordered read.',
                'sql' => 'SELECT TOP 20 ProductID, Name, ProductNumber, ListPrice FROM SalesLT.Product ORDER BY Name, ProductID'],
            'product_pk' => ['group' => '1. Basics', 'label' => 'Product by primary key', 'conn' => self::DEMO,
                'note' => 'Index seek: should read only a few pages.',
                'sql' => 'SELECT ProductID, Name, ProductNumber, Color, ListPrice, ModifiedDate FROM SalesLT.Product WHERE ProductID = ?', 'bindings' => [680]],
            'count_orders' => ['group' => '1. Basics', 'label' => 'COUNT(*) of 31k orders', 'conn' => self::FULL,
                'note' => 'Scans the narrowest index. Notice the logical reads; this is the cost that paginate() pays on every page.',
                'sql' => 'SELECT COUNT(*) AS orders FROM Sales.SalesOrderHeader'],

            // ---- Paging
            'page_count' => ['group' => '2. Paging', 'label' => 'Page 1 of orders (OFFSET), newest first', 'conn' => self::FULL,
                'note' => 'The page query only. paginate() adds a COUNT(*) on top (see item 4 in Basics), which is why the simple variant is faster under load.',
                'sql' => "$o ORDER BY h.OrderDate DESC, h.SalesOrderID OFFSET 0 ROWS FETCH NEXT 25 ROWS ONLY"],
            'page_deep' => ['group' => '2. Paging', 'label' => 'Deep page (OFFSET 30,000)', 'conn' => self::FULL,
                'note' => 'OFFSET still reads and discards every skipped row, so deep pages cost more. Compare with keyset below.',
                'sql' => "$o ORDER BY h.SalesOrderID OFFSET 30000 ROWS FETCH NEXT 25 ROWS ONLY"],
            'page_keyset' => ['group' => '2. Paging', 'label' => 'Same deep page using keyset (WHERE id >)', 'conn' => self::FULL,
                'note' => 'Same 25 rows as the deep page above, but seeks straight to them instead of skipping 30,000. Compare logical reads and time.',
                'sql' => 'SELECT TOP 25 h.SalesOrderID, h.SalesOrderNumber, h.OrderDate, h.CustomerID, h.TotalDue FROM Sales.SalesOrderHeader h WHERE h.SalesOrderID > ? ORDER BY h.SalesOrderID', 'bindings' => [73658]],
            'page_unstable' => ['group' => '2. Paging', 'label' => 'Paging WITHOUT a tie-breaker (wrong)', 'conn' => self::FULL,
                'note' => 'ORDER BY a non-unique column only. Ties can repeat or skip rows between pages. This is why the app always adds the primary key.',
                'sql' => "$o ORDER BY h.OrderDate OFFSET 100 ROWS FETCH NEXT 25 ROWS ONLY"],

            // ---- Search
            'like_prefix' => ['group' => '3. Search (LIKE)', 'label' => 'People: last name starts with "Sm"', 'conn' => self::FULL,
                'note' => 'Prefix match can use an index seek.',
                'sql' => "SELECT TOP 50 BusinessEntityID, FirstName, LastName FROM Person.Person WHERE LastName LIKE ? ESCAPE '\\' ORDER BY LastName, BusinessEntityID", 'bindings' => ['Sm%']],
            'like_contains' => ['group' => '3. Search (LIKE)', 'label' => 'People: last name contains "mit"', 'conn' => self::FULL,
                'note' => 'Leading wildcard forces a scan of every row. Roughly twice as slow under load.',
                'sql' => "SELECT TOP 50 BusinessEntityID, FirstName, LastName FROM Person.Person WHERE LastName LIKE ? ESCAPE '\\' ORDER BY LastName, BusinessEntityID", 'bindings' => ['%mit%']],
            'like_escape' => ['group' => '3. Search (LIKE)', 'label' => 'Literal percent sign, escaped', 'conn' => self::DEMO,
                'note' => 'The user typed "50%". Escaped, it matches only a literal %, so zero rows. Unescaped it would match everything.',
                'sql' => "SELECT ProductID, Name FROM SalesLT.Product WHERE Name LIKE ? ESCAPE '\\'", 'bindings' => ['%50\\%%']],
            'order_search' => ['group' => '3. Search (LIKE)', 'label' => 'Order number contains "4311"', 'conn' => self::FULL,
                'note' => 'Contains-search on 31k rows.',
                'sql' => "$o WHERE h.SalesOrderNumber LIKE ? ESCAPE '\\' ORDER BY h.SalesOrderID", 'bindings' => ['%4311%']],

            // ---- Joins and reports
            'order_detail' => ['group' => '4. Joins and reports', 'label' => 'One order with its lines (join)', 'conn' => self::FULL,
                'note' => 'Key lookup plus a small join. Fast.',
                'sql' => 'SELECT h.SalesOrderNumber, d.SalesOrderDetailID, p.Name, d.OrderQty, d.UnitPrice, d.LineTotal FROM Sales.SalesOrderHeader h JOIN Sales.SalesOrderDetail d ON d.SalesOrderID = h.SalesOrderID JOIN Production.Product p ON p.ProductID = d.ProductID WHERE h.SalesOrderID = ?', 'bindings' => [43659]],
            'top_products' => ['group' => '4. Joins and reports', 'label' => 'Top 20 products by revenue', 'conn' => self::FULL,
                'note' => 'Aggregates all 121k order lines. Heavy: about 150 requests per second at best.',
                'sql' => 'SELECT TOP 20 p.ProductID, p.Name, SUM(d.LineTotal) AS revenue, SUM(d.OrderQty) AS units FROM Sales.SalesOrderDetail d JOIN Production.Product p ON p.ProductID = d.ProductID GROUP BY p.ProductID, p.Name ORDER BY revenue DESC'],
            'sales_month' => ['group' => '4. Joins and reports', 'label' => 'Sales by month (whole history)', 'conn' => self::FULL,
                'note' => 'The heaviest report: about 70 requests per second. The sort of query worth caching.',
                'sql' => "SELECT YEAR(h.OrderDate) AS yr, MONTH(h.OrderDate) AS mo, COUNT(*) AS orders, SUM(h.TotalDue) AS total FROM Sales.SalesOrderHeader h GROUP BY YEAR(h.OrderDate), MONTH(h.OrderDate) ORDER BY yr, mo"],
            'territory' => ['group' => '4. Joins and reports', 'label' => 'Orders by sales territory', 'conn' => self::FULL,
                'note' => 'Group by over a join to a small lookup table.',
                'sql' => 'SELECT t.Name AS territory, COUNT(*) AS orders, SUM(h.TotalDue) AS total FROM Sales.SalesOrderHeader h JOIN Sales.SalesTerritory t ON t.TerritoryID = h.TerritoryID GROUP BY t.Name ORDER BY total DESC'],
            'big_result' => ['group' => '4. Joins and reports', 'label' => 'Large result: 20,000 order lines', 'conn' => self::FULL,
                'note' => 'Shows what a big result costs in PHP time and memory (compare "SQL ms" with "Total ms" and memory).',
                'sql' => 'SELECT TOP 20000 SalesOrderID, SalesOrderDetailID, ProductID, OrderQty, UnitPrice, LineTotal FROM Sales.SalesOrderDetail ORDER BY SalesOrderDetailID'],

            // ---- Data types
            'types' => ['group' => '5. Data types', 'label' => 'GUID, money, datetime and string types', 'conn' => self::DEMO,
                'note' => 'The driver returns numbers as strings and GUIDs in uppercase. Look at the values.',
                'sql' => 'SELECT TOP 5 ProductID, rowguid, StandardCost, ListPrice, Weight, SellStartDate, ModifiedDate, Name FROM SalesLT.Product ORDER BY ProductID'],
            'unicode' => ['group' => '5. Data types', 'label' => 'Unicode round trip', 'conn' => self::DEMO,
                'note' => 'Sends non-ASCII text out and back. Should return the text intact.',
                'sql' => 'SELECT ? AS sent, LEN(?) AS length', 'bindings' => ['Zoë café ñandú 東京 😀', 'Zoë café ñandú 東京 😀']],
            'nulls' => ['group' => '5. Data types', 'label' => 'NULL handling', 'conn' => self::DEMO,
                'note' => 'Products without a weight come back as NULL, not 0.',
                'sql' => 'SELECT TOP 5 ProductID, Name, Weight, CASE WHEN Weight IS NULL THEN \'NULL\' ELSE \'value\' END AS state FROM SalesLT.Product WHERE Weight IS NULL ORDER BY ProductID'],

            // ---- Edge cases and failures
            'empty' => ['group' => '6. Edge cases and failures', 'label' => 'Query that returns no rows', 'conn' => self::DEMO,
                'note' => 'Empty result is valid, not an error.',
                'sql' => 'SELECT * FROM SalesLT.Product WHERE ProductID = -1'],
            'slow_1s' => ['group' => '6. Edge cases and failures', 'label' => 'Deliberately slow: waits 1 second', 'conn' => self::DEMO,
                'note' => 'WAITFOR DELAY. Total time should be about 1,000 ms while logical reads are zero: slow does not always mean expensive.',
                'sql' => "WAITFOR DELAY '00:00:01'; SELECT 'done' AS result"],
            'err_div' => ['group' => '6. Edge cases and failures', 'label' => 'Error: divide by zero', 'conn' => self::DEMO, 'error' => true,
                'note' => 'A SQL error is reported once and is never retried (retrying cannot fix it).',
                'sql' => 'SELECT 1 / 0 AS boom'],
            'err_object' => ['group' => '6. Edge cases and failures', 'label' => 'Error: table does not exist', 'conn' => self::DEMO, 'error' => true,
                'note' => 'Invalid object name; friendly message plus the raw driver text.',
                'sql' => 'SELECT * FROM SalesLT.NoSuchTable'],
            'err_ro' => ['group' => '6. Edge cases and failures', 'label' => 'Read-only login tries to write', 'conn' => 'adventureworks_ro', 'error' => true,
                'note' => 'Runs as laravel_ro (db_datareader). SQL Server must refuse the UPDATE: permissions are enforced by the database, not the app.',
                'sql' => 'UPDATE SalesLT.Product SET Name = Name WHERE ProductID = -1'],

            // ---- Writes
            'write_one' => ['group' => '7. Writes (rolled back)', 'label' => 'Insert one row, then roll back', 'conn' => self::FULL, 'write' => true,
                'note' => 'Runs inside a transaction that is always rolled back, so nothing is stored. Includes the cost of INSERT and ROLLBACK.',
                'sql' => 'INSERT INTO lab.LoadWrites (worker, created, payload) VALUES (?, SYSUTCDATETIME(), ?)', 'bindings' => [0, 'query-lab demo row']],
            'write_batch' => ['group' => '7. Writes (rolled back)', 'label' => 'Insert 1,000 rows in one statement, roll back', 'conn' => self::FULL, 'write' => true,
                'note' => 'Set-based insert from a number sequence. One statement is far cheaper than 1,000 round trips.',
                'sql' => "INSERT INTO lab.LoadWrites (worker, created, payload) SELECT TOP 1000 1, SYSUTCDATETIME(), 'batch' FROM sys.all_objects a CROSS JOIN sys.all_objects b"],

            // ---- Timeouts and deadlocks (multi-session scenarios)
            'to_query' => ['group' => '8. Timeouts and deadlocks', 'label' => 'Query timeout: 1 s limit on a 3 s statement', 'conn' => self::FULL, 'error' => true, 'scenario' => 'query_timeout', 'once' => true,
                'note' => 'PDO::SQLSRV_ATTR_QUERY_TIMEOUT. The client gives up and reports "Query timeout expired". The server may keep working, so a timeout is not a rollback; always handle it.',
                'sql' => "-- client limit 1 s\nWAITFOR DELAY '00:00:03'; SELECT 1 AS x"],
            'to_lock' => ['group' => '8. Timeouts and deadlocks', 'label' => 'Lock timeout: session B blocked by session A', 'conn' => self::FULL, 'error' => true, 'scenario' => 'lock_timeout', 'once' => true,
                'note' => 'Session A updates row 1 and holds the lock. Session B (a separate connection) asks for the same row with SET LOCK_TIMEOUT 500 and fails with error 1222 after about half a second. Without a lock timeout B would wait indefinitely.',
                'sql' => "-- A: BEGIN TRAN; UPDATE lab.DeadlockDemo SET v = v + 1 WHERE id = 1;   (held)\n-- B: SET LOCK_TIMEOUT 500; UPDATE lab.DeadlockDemo SET v = v + 10 WHERE id = 1;   -- error 1222"],
            'to_dirty' => ['group' => '8. Timeouts and deadlocks', 'label' => 'Reader vs writer: default, locking, NOLOCK, READPAST', 'conn' => self::FULL, 'scenario' => 'dirty_read', 'once' => true,
                'note' => 'While A holds an uncommitted change (v = 99), B reads the row three ways. Depending on the database setting a plain read either waits or reads the last committed version (row versioning); READCOMMITTEDLOCK forces the classic wait, so it hits the lock timeout; NOLOCK returns the uncommitted value (a dirty read that may never become real); READPAST skips the locked row.',
                'sql' => "-- A: BEGIN TRAN; UPDATE lab.DeadlockDemo SET v = 99 WHERE id = 1;   (not committed)\n-- B: SELECT v ... WHERE id = 1   /  WITH (READCOMMITTEDLOCK)  /  WITH (NOLOCK)  /  WITH (READCOMMITTEDLOCK, READPAST)"],
            'dl' => ['group' => '8. Timeouts and deadlocks', 'label' => 'Deadlock: two sessions lock rows in opposite order', 'conn' => self::FULL, 'error' => true, 'scenario' => 'deadlock', 'once' => true,
                'note' => 'A locks row 1, a helper process (session B) locks row 2 then waits for row 1, then A asks for row 2: a cycle. SQL Server picks a victim within about a second (error 1205); here A has LOW deadlock priority so it is always the victim. The connector does not auto-retry this because the transaction was lost.',
                'sql' => "-- A: BEGIN TRAN; UPDATE lab.DeadlockDemo ... WHERE id = 1;\n-- B: BEGIN TRAN; UPDATE lab.DeadlockDemo ... WHERE id = 2;  UPDATE ... WHERE id = 1;   (waits for A)\n-- A: UPDATE lab.DeadlockDemo ... WHERE id = 2;   -- deadlock, A is the victim (1205)"],
            'dl_retry' => ['group' => '8. Timeouts and deadlocks', 'label' => 'Deadlock, then retry the whole transaction', 'conn' => self::FULL, 'scenario' => 'deadlock_retry', 'once' => true,
                'note' => 'Same deadlock, but the application catches error 1205 and runs the entire transaction again. Attempt 1 loses, attempt 2 succeeds because B has finished. This is the standard fix: deadlocks are retried at the transaction level.',
                'sql' => "-- repeat up to 3 times:\n--   BEGIN TRAN; update row 1; update row 2;   (competes with helper session B)\n--   on error 1205: roll back and start again"],
            'to_connect' => ['group' => '8. Timeouts and deadlocks', 'label' => 'Connect timeout: unreachable server, retried', 'conn' => self::FULL, 'error' => true, 'scenario' => 'connect_timeout', 'once' => true,
                'note' => 'Connects to an address that never answers, with a 2 s login timeout and 2 attempts through the retry wrapper (about 4 s plus a short back-off). Shows the connection-level retry giving up cleanly.',
                'sql' => '-- connect to 10.255.255.1:1433, LoginTimeout=2, 2 attempts'],
        ];
    }

    /** Grouped for the dropdown: group => [key => label]. */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::all() as $key => $q) {
            $out[$q['group']][$key] = $q['label'];
        }

        return $out;
    }
}
