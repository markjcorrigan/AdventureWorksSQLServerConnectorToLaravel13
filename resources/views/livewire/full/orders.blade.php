<div>
    <h1>Sales orders <span class="muted" style="font-size:13px">(full AdventureWorks, read-only)</span></h1>
    <div class="bar">
        <input type="search" class="grow" placeholder="Search order number, for example SO43…" wire:model.live.debounce.300ms="search">
    </div>
    <table>
        <thead><tr>
            <th><button wire:click="sortBy('SalesOrderID')">ID</button></th>
            <th>Number</th>
            <th><button wire:click="sortBy('OrderDate')">Order date{{ $sort === 'OrderDate' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th>Customer</th>
            <th class="num"><button wire:click="sortBy('TotalDue')">Total due{{ $sort === 'TotalDue' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
        </tr></thead>
        <tbody>
        @forelse ($rows as $o)
            <tr wire:key="fo{{ $o->SalesOrderID }}">
                <td class="muted">{{ $o->SalesOrderID }}</td>
                <td>{{ $o->SalesOrderNumber }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($o->OrderDate)->format('Y-m-d') }}</td>
                <td>{{ $o->CustomerID }}</td>
                <td class="num">{{ number_format((float) $o->TotalDue, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No orders found.</td></tr>
        @endforelse
        </tbody>
    </table>
    @include('partials.pager')
</div>
