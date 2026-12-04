<?php

namespace App\Repositories;

use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use App\Models\AdventureWorks\ProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CategoryRepository extends EloquentRepository
{
    protected function model(): string { return ProductCategory::class; }
    protected function searchable(): array { return ['Name']; }
    protected function sortable(): array { return ['ProductCategoryID', 'Name']; }

    protected function query(): Builder
    {
        return ProductCategory::query()->with('parent:ProductCategoryID,Name')->withCount('products');
    }

    /** All categories, for drop-downs. */
    public function options(): Collection
    {
        return ProductCategory::query()->orderBy('Name')->pluck('Name', 'ProductCategoryID');
    }
}
