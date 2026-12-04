<?php

namespace App\Repositories;

use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use App\Models\AdventureWorks\Customer;
use Illuminate\Database\Eloquent\Model;

class CustomerRepository extends EloquentRepository
{
    protected function model(): string { return Customer::class; }
    protected function searchable(): array { return ['FirstName', 'LastName', 'CompanyName', 'EmailAddress']; }
    protected function sortable(): array { return ['CustomerID', 'LastName', 'FirstName', 'CompanyName', 'EmailAddress']; }

    public function create(array $data): Model
    {
        // PasswordHash and PasswordSalt are NOT NULL in AdventureWorksLT; this lab never logs customers in.
        $customer = new Customer($data);
        $customer->forceFill(['PasswordHash' => 'n/a', 'PasswordSalt' => 'n/a'])->save();

        return $customer;
    }
}
