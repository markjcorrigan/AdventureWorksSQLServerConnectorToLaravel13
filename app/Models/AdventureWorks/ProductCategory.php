<?php

namespace App\Models\AdventureWorks;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCategory extends AdventureWorksModel
{
    protected $table = 'SalesLT.ProductCategory';
    protected $primaryKey = 'ProductCategoryID';

    protected $fillable = ['Name', 'ParentProductCategoryID'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'ParentProductCategoryID', 'ProductCategoryID');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'ProductCategoryID', 'ProductCategoryID');
    }
}
