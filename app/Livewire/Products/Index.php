<?php

namespace App\Livewire\Products;

use App\Livewire\Concerns\Crud;
use App\Repositories\CategoryRepository;
use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use App\Repositories\ProductRepository;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Index extends Component
{
    use Crud;

    public $Name = '';
    public $ProductNumber = '';
    public $Color = '';
    public $StandardCost = '';
    public $ListPrice = '';
    public $Size = '';
    public $Weight = '';
    public $ProductCategoryID = '';
    public $SellStartDate = '';
    public $SellEndDate = '';
    public $DiscontinuedDate = '';

    public string $categoryFilter = '';

    protected function repo(): EloquentRepository
    {
        return app(ProductRepository::class);
    }

    protected function permissionPrefix(): string
    {
        return 'products';
    }

    protected function formFields(): array
    {
        return ['Name', 'ProductNumber', 'Color', 'StandardCost', 'ListPrice', 'Size', 'Weight',
            'ProductCategoryID', 'SellStartDate', 'SellEndDate', 'DiscontinuedDate'];
    }

    protected function formDefaults(): array
    {
        return ['SellStartDate' => now()->format('Y-m-d')];
    }

    protected function rules(): array
    {
        return [
            'Name' => 'required|max:50',
            'ProductNumber' => ['required', 'max:25',
                Rule::unique('adventureworks.SalesLT.Product', 'ProductNumber')->ignore($this->editingId, 'ProductID')],
            'Color' => 'nullable|max:15',
            'StandardCost' => 'required|numeric|min:0',
            'ListPrice' => 'required|numeric|min:0',
            'Size' => 'nullable|max:5',
            'Weight' => 'nullable|numeric|min:0',
            'ProductCategoryID' => ['nullable', 'integer', Rule::exists('adventureworks.SalesLT.ProductCategory', 'ProductCategoryID')],
            'SellStartDate' => 'required|date',
            'SellEndDate' => 'nullable|date|after_or_equal:SellStartDate',
            'DiscontinuedDate' => 'nullable|date',
        ];
    }

    public function updatingCategoryFilter(): void
    {
        $this->resetPage();
    }

    private function safeOptions()
    {
        try {
            return app(CategoryRepository::class)->options();
        } catch (\Throwable) {
            return collect();
        }
    }

    public function render()
    {
        return view('livewire.products.index', [
            'rows' => $this->paginator(['category' => $this->categoryFilter]),
            'categories' => $this->safeOptions(),
        ])->title('Products');
    }
}
