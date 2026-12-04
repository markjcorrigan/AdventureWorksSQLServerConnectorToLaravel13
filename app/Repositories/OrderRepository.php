<?php

namespace App\Repositories;

use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use App\Models\AdventureWorks\SalesOrderHeader;
use Illuminate\Database\Eloquent\Builder;

/** Orders are read-only in this lab. */
class OrderRepository extends EloquentRepository
{
    protected function model(): string { return SalesOrderHeader::class; }
    protected function searchable(): array { return ['SalesOrderNumber', 'PurchaseOrderNumber']; }
    protected function sortable(): array { return ['SalesOrderID', 'OrderDate', 'TotalDue', 'Status']; }

    protected function query(): Builder
    {
        return SalesOrderHeader::query()->with('customer:CustomerID,FirstName,LastName,CompanyName');
    }

    public function findWithDetails(int $id): ?SalesOrderHeader
    {
        return SalesOrderHeader::query()->with(['customer', 'details.product:ProductID,Name,ProductNumber'])->find($id);
    }
}
