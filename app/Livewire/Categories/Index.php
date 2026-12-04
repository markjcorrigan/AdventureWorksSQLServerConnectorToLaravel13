<?php

namespace App\Livewire\Categories;

use App\Livewire\Concerns\Crud;
use App\Repositories\CategoryRepository;
use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Index extends Component
{
    use Crud;

    public $Name = '';
    public $ParentProductCategoryID = '';

    protected function repo(): EloquentRepository
    {
        return app(CategoryRepository::class);
    }

    protected function permissionPrefix(): string
    {
        return 'categories';
    }

    protected function formFields(): array
    {
        return ['Name', 'ParentProductCategoryID'];
    }

    protected function rules(): array
    {
        return [
            'Name' => 'required|max:50',
            'ParentProductCategoryID' => ['nullable', 'integer',
                Rule::exists('adventureworks.SalesLT.ProductCategory', 'ProductCategoryID'),
                Rule::notIn([$this->editingId])],
        ];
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
        return view('livewire.categories.index', [
            'rows' => $this->paginator(),
            'options' => $this->safeOptions(),
        ])->title('Categories');
    }
}
