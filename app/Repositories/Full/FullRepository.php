<?php

namespace App\Repositories\Full;

use App\Services\AdventureWorksConnector;
use Lab\SqlsrvConnector\Like;
use Illuminate\Database\Connection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/** Read and write queries over the full AdventureWorks database, used by the load-test endpoints. */
class FullRepository
{
    public const SORTS = ['SalesOrderID', 'OrderDate', 'TotalDue', 'CustomerID'];

    public function __construct(private AdventureWorksConnector $connector)
    {
    }

    public function db(): Connection
    {
        return $this->connector->on('adventureworks_full')->connection();
    }

    public function connector(): AdventureWorksConnector
    {
        return $this->connector->on('adventureworks_full');
    }

    private function orderQuery(string $search)
    {
        $q = $this->db()->table('Sales.SalesOrderHeader as h')
            ->select('h.SalesOrderID', 'h.SalesOrderNumber', 'h.OrderDate', 'h.CustomerID', 'h.Status', 'h.SubTotal', 'h.TotalDue');
        if ($search !== '') {
            $q->whereRaw('h.SalesOrderNumber like ?' . Like::SQL_ESCAPE, [Like::contains($search)]);
        }

        return $q;
    }

    /** Exact total (COUNT(*)) plus one page. */
    public function orders(int $page, int $perPage, string $sort, string $dir, string $search = ''): LengthAwarePaginator
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'SalesOrderID';
        $dir = strtolower($dir) === 'desc' ? 'desc' : 'asc';
        $q = $this->orderQuery($search)->orderBy("h.$sort", $dir);
        if ($sort !== 'SalesOrderID') {
            $q->orderBy('h.SalesOrderID');
        }

        return $q->paginate($perPage, ['*'], 'page', $page);
    }

    /** Same page without the COUNT(*) (fetches one extra row to know whether there is a next page). */
    public function ordersSimple(int $page, int $perPage, string $sort, string $dir, string $search = ''): Paginator
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'SalesOrderID';
        $dir = strtolower($dir) === 'desc' ? 'desc' : 'asc';
        $q = $this->orderQuery($search)->orderBy("h.$sort", $dir);
        if ($sort !== 'SalesOrderID') {
            $q->orderBy('h.SalesOrderID');
        }

        return $q->simplePaginate($perPage, ['*'], 'page', $page);
    }

    public function order(int $id): ?array
    {
        $h = $this->db()->table('Sales.SalesOrderHeader')->where('SalesOrderID', $id)->first();
        if (! $h) {
            return null;
        }
        $lines = $this->db()->table('Sales.SalesOrderDetail as d')
            ->join('Production.Product as p', 'p.ProductID', '=', 'd.ProductID')
            ->where('d.SalesOrderID', $id)
            ->orderBy('d.SalesOrderDetailID')
            ->get(['d.SalesOrderDetailID', 'p.Name', 'p.ProductNumber', 'd.OrderQty', 'd.UnitPrice', 'd.LineTotal']);

        return ['header' => $h, 'lines' => $lines];
    }

    /** $prefix = true can use the (LastName, FirstName) index; false is a '%text%' scan. */
    public function people(string $term, bool $prefix, int $limit = 25)
    {
        $like = $prefix ? Like::startsWith($term) : Like::contains($term);

        return $this->db()->table('Person.Person')
            ->whereRaw('LastName like ?' . Like::SQL_ESCAPE, [$like])
            ->orderBy('LastName')->orderBy('FirstName')->orderBy('BusinessEntityID')
            ->limit($limit)
            ->get(['BusinessEntityID', 'FirstName', 'LastName', 'PersonType']);
    }

    /** Heavy aggregate: 121k order lines joined to 31k headers, grouped by year-month. */
    public function salesByMonth()
    {
        return $this->db()->select(<<<'SQL'
            SELECT YEAR(h.OrderDate) AS y, MONTH(h.OrderDate) AS m, COUNT(DISTINCT h.SalesOrderID) AS orders,
                   SUM(d.OrderQty) AS units, SUM(d.LineTotal) AS revenue
            FROM Sales.SalesOrderHeader h
            JOIN Sales.SalesOrderDetail d ON d.SalesOrderID = h.SalesOrderID
            GROUP BY YEAR(h.OrderDate), MONTH(h.OrderDate)
            ORDER BY y, m
            SQL);
    }

    public function topProducts(int $limit)
    {
        return $this->db()->select(<<<'SQL'
            SELECT TOP (?) p.ProductID, p.Name, SUM(d.OrderQty) AS units, SUM(d.LineTotal) AS revenue
            FROM Sales.SalesOrderDetail d
            JOIN Production.Product p ON p.ProductID = d.ProductID
            GROUP BY p.ProductID, p.Name
            ORDER BY revenue DESC, p.ProductID
            SQL, [$limit]);
    }

    public function write(int $worker, string $payload): int
    {
        return $this->db()->transaction(fn () => $this->db()->table('lab.LoadWrites')->insertGetId(['worker' => $worker, 'payload' => $payload]));
    }

    public function holdConnection(int $ms): void
    {
        $this->db()->statement('WAITFOR DELAY ?', [gmdate('H:i:s', intdiv($ms, 1000)).'.'.str_pad((string) ($ms % 1000), 3, '0', STR_PAD_LEFT)]);
    }
}
