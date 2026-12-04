<?php

namespace App\Models\AdventureWorks;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends AdventureWorksModel
{
    protected $table = 'SalesLT.Product';
    protected $primaryKey = 'ProductID';

    protected $fillable = [
        'Name', 'ProductNumber', 'Color', 'StandardCost', 'ListPrice', 'Size',
        'Weight', 'ProductCategoryID', 'SellStartDate', 'SellEndDate', 'DiscontinuedDate',
    ];

    // Large binary column stays out of ordinary queries and JSON.
    protected $hidden = ['ThumbNailPhoto'];

    protected function casts(): array
    {
        return [
            'StandardCost' => 'decimal:2',
            'ListPrice' => 'decimal:2',
            'Weight' => 'decimal:2',
            'SellStartDate' => 'datetime',
            'SellEndDate' => 'datetime',
            'DiscontinuedDate' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'ProductCategoryID', 'ProductCategoryID');
    }

    public function orderDetails(): HasMany
    {
        return $this->hasMany(SalesOrderDetail::class, 'ProductID', 'ProductID');
    }
}
