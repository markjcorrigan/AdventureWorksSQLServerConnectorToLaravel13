<?php

namespace App\Livewire\Customers;

use App\Livewire\Concerns\Crud;
use App\Repositories\CustomerRepository;
use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use Livewire\Component;

class Index extends Component
{
    use Crud;

    public $Title = '';
    public $FirstName = '';
    public $MiddleName = '';
    public $LastName = '';
    public $Suffix = '';
    public $CompanyName = '';
    public $SalesPerson = '';
    public $EmailAddress = '';
    public $Phone = '';

    protected function repo(): EloquentRepository
    {
        return app(CustomerRepository::class);
    }

    protected function permissionPrefix(): string
    {
        return 'customers';
    }

    protected function formFields(): array
    {
        return ['Title', 'FirstName', 'MiddleName', 'LastName', 'Suffix', 'CompanyName', 'SalesPerson', 'EmailAddress', 'Phone'];
    }

    protected function rules(): array
    {
        return [
            'Title' => 'nullable|max:8',
            'FirstName' => 'required|max:50',
            'MiddleName' => 'nullable|max:50',
            'LastName' => 'required|max:50',
            'Suffix' => 'nullable|max:10',
            'CompanyName' => 'nullable|max:128',
            'SalesPerson' => 'nullable|max:256',
            'EmailAddress' => 'nullable|email|max:50',
            'Phone' => 'nullable|max:25',
        ];
    }

    public function render()
    {
        return view('livewire.customers.index', ['rows' => $this->paginator()])->title('Customers');
    }
}
