<?php

namespace App\Models\AdventureWorks;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrderHeader extends AdventureWorksModel
{
    protected $table = 'SalesLT.SalesOrderHeader';
    protected $primaryKey = 'SalesOrderID';

    protected function casts(): array
    {
        return [
            'OrderDate' => 'datetime',
            'DueDate' => 'datetime',
            'ShipDate' => 'datetime',
            'SubTotal' => 'decimal:2',
            'TaxAmt' => 'decimal:2',
            'Freight' => 'decimal:2',
            'TotalDue' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'CustomerID', 'CustomerID');
    }

    public function details(): HasMany
    {
        return $this->hasMany(SalesOrderDetail::class, 'SalesOrderID', 'SalesOrderID');
    }
}
