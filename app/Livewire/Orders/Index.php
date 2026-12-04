<?php

namespace App\Livewire\Orders;

use App\Repositories\OrderRepository;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';
    public string $sort = 'OrderDate';
    public string $direction = 'desc';
    public ?int $viewingId = null;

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

    public function view(int $id): void
    {
        $this->viewingId = $this->viewingId === $id ? null : $id;
    }

    public string $error = '';

    public function render(OrderRepository $orders)
    {
        abort_unless(auth()->user()?->can('orders.view'), 403);
        $this->error = '';
        try {
            $rows = $orders->paginate($this->search, $this->sort, $this->direction);
            $order = $this->viewingId ? $orders->findWithDetails($this->viewingId) : null;
        } catch (\Throwable $e) {
            $this->error = 'Cannot read from SQL Server right now: '.mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200, '...');
            $rows = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15);
            $order = null;
        }

        return view('livewire.orders.index', ['rows' => $rows, 'order' => $order])->title('Orders');
    }
}
