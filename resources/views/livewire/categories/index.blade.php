<div>
    <h1>Product categories</h1>
    @include('partials.flash')
    <div class="bar">
        <input type="search" class="grow" placeholder="Search category name…" wire:model.live.debounce.300ms="search">
        @can('categories.create')
            <button type="button" class="primary" wire:click="create">+ New category</button>
        @endcan
    </div>

    @if ($showForm)
        <form class="card" wire:submit="save">
            <strong>{{ $editingId ? "Edit category #{$editingId}" : 'New category' }}</strong>
            <div class="grid" style="margin-top:10px">
                <div><label>Name *</label><input wire:model="Name">@error('Name')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Parent category</label>
                    <select wire:model="ParentProductCategoryID"><option value="">— none (top level) —</option>
                        @foreach ($options as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                    </select>@error('ParentProductCategoryID')<div class="err">{{ $message }}</div>@enderror</div>
            </div>
            <div style="margin-top:12px; display:flex; gap:8px">
                <button type="submit" class="primary">Save</button>
                <button type="button" wire:click="cancel">Cancel</button>
            </div>
        </form>
    @endif

    <table>
        <thead><tr>
            <th><button wire:click="sortBy('ProductCategoryID')">ID{{ $sort === 'ProductCategoryID' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th><button wire:click="sortBy('Name')">Name{{ $sort === 'Name' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th>Parent</th><th class="num">Products</th><th></th>
        </tr></thead>
        <tbody>
        @forelse ($rows as $c)
            <tr wire:key="c{{ $c->ProductCategoryID }}">
                <td class="muted">{{ $c->ProductCategoryID }}</td>
                <td>{{ $c->Name }}</td>
                <td>{{ $c->parent?->Name ?? '—' }}</td>
                <td class="num">{{ $c->products_count }}</td>
                <td class="actions">
                    @can('categories.edit') <button wire:click="edit({{ $c->ProductCategoryID }})">Edit</button> @endcan
                    @can('categories.delete') <button class="danger" wire:click="delete({{ $c->ProductCategoryID }})" wire:confirm="Delete {{ $c->Name }}?">Delete</button> @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No categories found.</td></tr>
        @endforelse
        </tbody>
    </table>
    @include('partials.pager')
</div>
