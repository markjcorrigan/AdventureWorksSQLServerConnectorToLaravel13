<div>
    <h1>Customers</h1>
    @include('partials.flash')
    <div class="bar">
        <input type="search" class="grow" placeholder="Search name, company or email…" wire:model.live.debounce.300ms="search">
        @can('customers.create')
            <button type="button" class="primary" wire:click="create">+ New customer</button>
        @endcan
    </div>

    @if ($showForm)
        <form class="card" wire:submit="save">
            <strong>{{ $editingId ? "Edit customer #{$editingId}" : 'New customer' }}</strong>
            <div class="grid" style="margin-top:10px">
                <div><label>Title</label><input wire:model="Title">@error('Title')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>First name *</label><input wire:model="FirstName">@error('FirstName')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Middle name</label><input wire:model="MiddleName">@error('MiddleName')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Last name *</label><input wire:model="LastName">@error('LastName')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Suffix</label><input wire:model="Suffix">@error('Suffix')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Company</label><input wire:model="CompanyName">@error('CompanyName')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Sales person</label><input wire:model="SalesPerson">@error('SalesPerson')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Email</label><input wire:model="EmailAddress">@error('EmailAddress')<div class="err">{{ $message }}</div>@enderror</div>
                <div><label>Phone</label><input wire:model="Phone">@error('Phone')<div class="err">{{ $message }}</div>@enderror</div>
            </div>
            <div style="margin-top:12px; display:flex; gap:8px">
                <button type="submit" class="primary">Save</button>
                <button type="button" wire:click="cancel">Cancel</button>
            </div>
        </form>
    @endif

    <table>
        <thead><tr>
            @foreach (['CustomerID' => 'ID', 'LastName' => 'Name', 'CompanyName' => 'Company', 'EmailAddress' => 'Email'] as $col => $label)
                <th><button wire:click="sortBy('{{ $col }}')">{{ $label }}{{ $sort === $col ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            @endforeach
            <th>Phone</th><th></th>
        </tr></thead>
        <tbody>
        @forelse ($rows as $c)
            <tr wire:key="cu{{ $c->CustomerID }}">
                <td class="muted">{{ $c->CustomerID }}</td>
                <td>{{ $c->full_name }}</td>
                <td>{{ $c->CompanyName }}</td>
                <td>{{ $c->EmailAddress }}</td>
                <td>{{ $c->Phone }}</td>
                <td class="actions">
                    @can('customers.edit') <button wire:click="edit({{ $c->CustomerID }})">Edit</button> @endcan
                    @can('customers.delete') <button class="danger" wire:click="delete({{ $c->CustomerID }})" wire:confirm="Delete {{ $c->full_name }}?">Delete</button> @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">No customers found.</td></tr>
        @endforelse
        </tbody>
    </table>
    @include('partials.pager')
</div>
