<?php

namespace App\Livewire\Concerns;

use Lab\SqlsrvConnector\Repositories\EloquentRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Livewire\WithPagination;

/**
 * Shared list/search/sort/create/edit/delete behaviour for the CRUD pages.
 * A component supplies: repo(), formFields(), rules() and its own public form properties.
 */
trait Crud
{
    use WithPagination;

    public string $search = '';
    public string $sort = '';
    public string $direction = 'asc';
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $message = '';
    public string $error = '';

    abstract protected function repo(): EloquentRepository;

    /** Permission prefix, e.g. 'products' for products.view / .create / .edit / .delete. */
    abstract protected function permissionPrefix(): string;

    /**
     * Server-side check for every action. Hiding a button is not security: Livewire actions can be
     * called directly, so each one asks again. Sets a message and returns false when denied.
     */
    protected function allowed(string $ability): bool
    {
        if (auth()->user()?->can($this->permissionPrefix().'.'.$ability)) {
            return true;
        }
        $this->error = "You do not have permission to {$ability} here.";
        $this->message = '';

        return false;
    }

    /** @return list<string> */
    abstract protected function formFields(): array;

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

    public function create(): void
    {
        if (! $this->allowed('create')) {
            return;
        }
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetForm();
        $model = $this->repo()->find($id);
        if (! $model) {
            $this->error = "Record {$id} no longer exists.";

            return;
        }
        foreach ($this->formFields() as $field) {
            $value = $model->{$field};
            $this->{$field} = $value instanceof CarbonInterface ? $value->format('Y-m-d') : ($value ?? '');
        }
        $this->editingId = $id;
        $this->showForm = true;
    }

    public function save(): void
    {
        if (! $this->allowed($this->editingId ? 'edit' : 'create')) {
            return;
        }
        $this->validate();
        $data = [];
        foreach ($this->formFields() as $field) {
            $data[$field] = $this->{$field} === '' ? null : $this->{$field};
        }

        try {
            if ($this->editingId) {
                $this->repo()->update($this->editingId, $data);
                $this->message = 'Saved changes.';
            } else {
                $created = $this->repo()->create($data);
                $this->message = 'Created record #'.$created->getKey().'.';
            }
            $this->resetForm(keepMessage: true);
        } catch (QueryException $e) {
            $this->error = $this->friendly($e, 'save');
        }
    }

    public function delete(int $id): void
    {
        if (! $this->allowed('delete')) {
            return;
        }
        $this->resetForm();
        try {
            $this->repo()->delete($id);
            $this->message = "Deleted record #{$id}.";
        } catch (QueryException $e) {
            $this->error = $this->friendly($e, 'delete');
        }
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    protected function resetForm(bool $keepMessage = false): void
    {
        $this->reset($this->formFields());
        foreach ($this->formDefaults() as $field => $value) {
            $this->{$field} = $value;
        }
        $this->resetValidation();
        $this->editingId = null;
        $this->showForm = false;
        $this->error = '';
        if (! $keepMessage) {
            $this->message = '';
        }
    }

    /** @return array<string, mixed> */
    protected function formDefaults(): array
    {
        return [];
    }

    protected function friendly(QueryException $e, string $action): string
    {
        return \Lab\SqlsrvConnector\ErrorMessages::friendly($e, $action);
    }

    /** Page of rows; if SQL Server is unreachable, shows an empty page plus a message instead of a 500. */
    protected function paginator(array $filters = [])
    {
        abort_unless(auth()->user()?->can($this->permissionPrefix().'.view'), 403);

        try {
            return $this->repo()->paginate($this->search, $this->sort, $this->direction, 15, $filters);
        } catch (\Throwable $e) {
            $this->error = 'Cannot read from SQL Server right now: '.mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200, '...');

            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15);
        }
    }
}
