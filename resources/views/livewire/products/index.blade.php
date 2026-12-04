<div>
    <h1>Products</h1>
    @include('partials.flash')

    <div class="bar">
        <input type="search" class="grow" placeholder="Search name, product number or colour…" wire:model.live.debounce.300ms="search">
        <select wire:model.live="categoryFilter">
            <option value="">All categories</option>
            @foreach ($categories as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
        </select>
        @can('products.create')
            <button type="button" class="primary" wire:click="create">+ New product</button>
        @endcan
    </div>

    @if ($showForm)
        <form class="card" wire:submit="save">
            <strong>{{ $editingId ? "Edit product #{$editingId}" : 'New product' }}</strong>
            <div class="grid" style="margin-top:10px">
                <div><label>Name *</label><input wire:model="Name">@error('Name')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Product number *</label><input wire:model="ProductNumber">@error('ProductNumber')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Category</label>
                    <select wire:model="ProductCategoryID"><option value="">—</option>
                        @foreach ($categories as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                    </select>@error('ProductCategoryID')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Colour</label><input wire:model="Color">@error('Color')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Size</label><input wire:model="Size">@error('Size')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Weight</label><input wire:model="Weight">@error('Weight')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Standard cost *</label><input wire:model="StandardCost">@error('StandardCost')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>List price *</label><input wire:model="ListPrice">@error('ListPrice')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Sell start *</label><input type="date" wire:model="SellStartDate">@error('SellStartDate')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Sell end</label><input type="date" wire:model="SellEndDate">@error('SellEndDate')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Discontinued</label><input type="date" wire:model="DiscontinuedDate">@error('DiscontinuedDate')<div class="err">{{ $message }}</div>@enderror</div>
            </div>
            <div style="margin-top:12px; display:flex; gap:8px">
                <button type="submit" class="primary">Save</button>
                <button type="button" wire:click="cancel">Cancel</button>
            </div>
        </form>
    @endif

    <table>
        <thead><tr>
            @foreach (['ProductID' => 'ID', 'Name' => 'Name', 'ProductNumber' => 'Number', 'Color' => 'Colour'] as $col => $label)
                <th><button wire:click="sortBy('{{ $col }}')">{{ $label }}{{ $sort === $col ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            @endforeach
            <th>Category</th>
            <th class="num"><button wire:click="sortBy('StandardCost')">Cost{{ $sort === 'StandardCost' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th class="num"><button wire:click="sortBy('ListPrice')">List price{{ $sort === 'ListPrice' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th></th>
        </tr></thead>
        <tbody>
        @forelse ($rows as $p)
            <tr wire:key="p{{ $p->ProductID }}">
                <td class="muted">{{ $p->ProductID }}</td>
                <td>{{ $p->Name }}@if ($p->DiscontinuedDate) <span class="pill">discontinued</span>@endif</td>
                <td>{{ $p->ProductNumber }}</td>
                <td>{{ $p->Color }}</td>
                <td>{{ $p->category?->Name }}</td>
                <td class="num">{{ number_format((float) $p->StandardCost, 2) }}</td>
                <td class="num">{{ number_format((float) $p->ListPrice, 2) }}</td>
                <td class="actions">
                    @can('products.edit') <button wire:click="edit({{ $p->ProductID }})">Edit</button> @endcan
                    @can('products.delete') <button class="danger" wire:click="delete({{ $p->ProductID }})" wire:confirm="Delete {{ $p->Name }}?">Delete</button> @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">No products found.</td></tr>
        @endforelse
        </tbody>
    </table>
    @include('partials.pager')
</div>
