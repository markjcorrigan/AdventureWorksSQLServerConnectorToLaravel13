<?php

namespace App\Livewire\Full;

use App\Repositories\Full\FullRepository;
use Livewire\Component;
use Livewire\WithPagination;

/** Full-database order browser (31k rows): search, sort and paging; target of the Livewire load scenario. */
class Orders extends Component
{
    use WithPagination;

    public string $search = '';
    public string $sort = 'OrderDate';
    public string $direction = 'desc';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        $this->direction = ($this->sort === $field && $this->direction === 'asc') ? 'desc' : 'asc';
        $this->sort = $field;
        $this->resetPage();
    }

    public function render(FullRepository $repo)
    {
        abort_unless(auth()->user()?->can('fullorders.view'), 403);

        return view('livewire.full.orders', [
            'rows' => $repo->orders($this->getPage(), 25, $this->sort, $this->direction, $this->search),
        ])->title('Orders (full database)');
    }
}
