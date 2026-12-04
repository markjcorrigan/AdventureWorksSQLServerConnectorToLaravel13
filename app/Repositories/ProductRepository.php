<?php

namespace App\Repositories;

use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use App\Models\AdventureWorks\Product;
use Illuminate\Database\Eloquent\Builder;

class ProductRepository extends EloquentRepository
{
    protected function model(): string { return Product::class; }
    protected function searchable(): array { return ['Name', 'ProductNumber', 'Color']; }
    protected function sortable(): array { return ['ProductID', 'Name', 'ProductNumber', 'Color', 'ListPrice', 'StandardCost']; }

    protected function query(): Builder
    {
        return Product::query()->with('category:ProductCategoryID,Name');
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category'])) {
            $query->where('ProductCategoryID', (int) $filters['category']);
        }
    }
}
