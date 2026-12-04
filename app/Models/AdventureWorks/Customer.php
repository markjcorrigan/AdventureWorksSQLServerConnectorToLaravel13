<?php

namespace App\Models\AdventureWorks;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends AdventureWorksModel
{
    protected $table = 'SalesLT.Customer';
    protected $primaryKey = 'CustomerID';

    protected $fillable = [
        'Title', 'FirstName', 'MiddleName', 'LastName', 'Suffix', 'CompanyName',
        'SalesPerson', 'EmailAddress', 'Phone',
    ];

    protected $hidden = ['PasswordHash', 'PasswordSalt'];

    public function orders(): HasMany
    {
        return $this->hasMany(SalesOrderHeader::class, 'CustomerID', 'CustomerID');
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->FirstName} {$this->LastName}");
    }
}
