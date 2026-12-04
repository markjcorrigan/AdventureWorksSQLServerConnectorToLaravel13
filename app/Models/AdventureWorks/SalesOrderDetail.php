<?php

namespace App\Models\AdventureWorks;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderDetail extends AdventureWorksModel
{
    protected $table = 'SalesLT.SalesOrderDetail';
    protected $primaryKey = 'SalesOrderDetailID';

    protected function casts(): array
    {
        return ['UnitPrice' => 'decimal:2', 'UnitPriceDiscount' => 'decimal:2', 'LineTotal' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrderHeader::class, 'SalesOrderID', 'SalesOrderID');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'ProductID', 'ProductID');
    }
}
