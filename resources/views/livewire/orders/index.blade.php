<div>
    <h1>Sales orders <span class="muted" style="font-size:13px">(read-only)</span></h1>
    @if ($error) <div class="flash error">{{ $error }}</div> @endif
    <div class="bar">
        <input type="search" class="grow" placeholder="Search order or PO number…" wire:model.live.debounce.300ms="search">
    </div>

    @if ($order)
        <div class="card">
            <strong>{{ $order->SalesOrderNumber }}</strong> · {{ $order->customer?->CompanyName ?? $order->customer?->full_name }}
            · ordered {{ $order->OrderDate?->format('Y-m-d') }} · total {{ number_format((float) $order->TotalDue, 2) }}
            <button type="button" style="float:right" wire:click="view({{ $order->SalesOrderID }})">Close</button>
            <table style="margin-top:10px">
                <thead><tr><th>Product</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Discount</th><th class="num">Line total</th></tr></thead>
                <tbody>
                @foreach ($order->details as $d)
                    <tr><td>{{ $d->product?->Name }} <span class="muted">{{ $d->product?->ProductNumber }}</span></td>
                        <td class="num">{{ $d->OrderQty }}</td><td class="num">{{ number_format((float) $d->UnitPrice, 2) }}</td>
                        <td class="num">{{ number_format((float) $d->UnitPriceDiscount, 2) }}</td><td class="num">{{ number_format((float) $d->LineTotal, 2) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <table>
        <thead><tr>
            <th><button wire:click="sortBy('SalesOrderID')">ID{{ $sort === 'SalesOrderID' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th>Number</th>
            <th><button wire:click="sortBy('OrderDate')">Order date{{ $sort === 'OrderDate' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th>Customer</th>
            <th class="num"><button wire:click="sortBy('TotalDue')">Total due{{ $sort === 'TotalDue' ? ($direction === 'asc' ? ' ▲' : ' ▼') : '' }}</button></th>
            <th></th>
        </tr></thead>
        <tbody>
        @forelse ($rows as $o)
            <tr wire:key="o{{ $o->SalesOrderID }}">
                <td class="muted">{{ $o->SalesOrderID }}</td>
                <td>{{ $o->SalesOrderNumber }}</td>
                <td>{{ $o->OrderDate?->format('Y-m-d') }}</td>
                <td>{{ $o->customer?->CompanyName ?? $o->customer?->full_name }}</td>
                <td class="num">{{ number_format((float) $o->TotalDue, 2) }}</td>
                <td class="actions"><button wire:click="view({{ $o->SalesOrderID }})">Lines</button></td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">No orders found.</td></tr>
        @endforelse
        </tbody>
    </table>
    @include('partials.pager')
</div>
