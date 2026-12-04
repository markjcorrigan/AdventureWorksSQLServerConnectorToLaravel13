<?php

namespace Lab\SqlsrvConnector\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lab\SqlsrvConnector\Like;

/**
 * Generic repository over one Eloquent model. Subclasses name the model, the searchable columns and
 * the sortable columns (whitelist). SQL Server needs an ORDER BY for OFFSET/FETCH paging, so one is
 * always applied, with the primary key as tie-breaker so rows never repeat or vanish between pages.
 */
abstract class EloquentRepository
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** @return list<string> */
    abstract protected function searchable(): array;

    /** @return list<string> */
    abstract protected function sortable(): array;

    protected function query(): Builder
    {
        return ($this->model())::query();
    }

    protected function keyName(): string
    {
        return (new ($this->model()))->getKeyName();
    }

    public function paginate(string $search = '', string $sort = '', string $direction = 'asc', int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query();
        $this->applyFilters($query, $filters);

        if ($search !== '') {
            $pattern = Like::contains($search);
            $grammar = $query->getQuery()->getGrammar();
            $query->where(function (Builder $q) use ($pattern, $grammar) {
                foreach ($this->searchable() as $column) {
                    $q->orWhereRaw($grammar->wrap($column).' like ?'.Like::SQL_ESCAPE, [$pattern]);
                }
            });
        }

        $sort = in_array($sort, $this->sortable(), true) ? $sort : $this->keyName();
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sort, $direction);
        if ($sort !== $this->keyName()) {
            $query->orderBy($this->keyName());
        }

        return $query->paginate($perPage);
    }

    protected function applyFilters(Builder $query, array $filters): void
    {
        //
    }

    public function find(int $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function create(array $data): Model
    {
        return $this->query()->create($data);
    }

    public function update(int $id, array $data): Model
    {
        $model = $this->query()->findOrFail($id);
        $model->update($data);

        return $model;
    }

    public function delete(int $id): void
    {
        $this->query()->findOrFail($id)->delete();
    }
}
