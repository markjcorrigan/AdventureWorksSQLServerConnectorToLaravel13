<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'AdventureWorksLT' }} Â· SQL Server Lab</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 14px/1.45 system-ui, Segoe UI, Arial, sans-serif; margin: 0; color: #1f2933; background: #f4f6f8; }
        nav { background: #243b53; padding: 0 20px; display: flex; align-items: center; gap: 4px; }
        nav a { color: #d9e2ec; text-decoration: none; padding: 12px 14px; }
        nav a:hover { background: #334e68; }
        nav a.active { background: #f4f6f8; color: #243b53; font-weight: 600; }
        nav .spacer { flex: 1; }
        main { max-width: 1200px; margin: 20px auto; padding: 0 20px; }
        h1 { font-size: 22px; margin: 0 0 14px; }
        .bar { display: flex; gap: 10px; align-items: center; margin-bottom: 12px; flex-wrap: wrap; }
        .bar .grow { flex: 1; }
        input, select, textarea { font: inherit; padding: 6px 8px; border: 1px solid #bcccdc; border-radius: 4px; background: #fff; }
        input:focus, select:focus { outline: 2px solid #9fb3c8; }
        label { display: block; font-weight: 600; font-size: 12px; margin-bottom: 3px; color: #486581; }
        button, .btn { font: inherit; padding: 6px 12px; border: 1px solid #829ab1; border-radius: 4px; background: #fff; cursor: pointer; color: #243b53; text-decoration: none; display: inline-block; }
        button:hover, .btn:hover { background: #e4ebf2; }
        .primary { background: #2f6fed; border-color: #2f6fed; color: #fff; }
        .primary:hover { background: #2559c4; }
        .danger { color: #b42318; border-color: #e5a29c; }
        .danger:hover { background: #fdeceb; }
        table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid #d9e2ec; }
        th, td { padding: 7px 10px; text-align: left; border-bottom: 1px solid #e4ebf2; }
        th { background: #f0f4f8; font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #486581; white-space: nowrap; }
        th button { all: unset; cursor: pointer; }
        td.num, th.num { text-align: right; }
        td.actions { white-space: nowrap; text-align: right; }
        .card { background: #fff; border: 1px solid #d9e2ec; border-radius: 6px; padding: 16px; margin-bottom: 14px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
        .grid input, .grid select { width: 100%; }
        .err { color: #b42318; font-size: 12px; margin-top: 2px; }
        .flash { padding: 9px 12px; border-radius: 4px; margin-bottom: 12px; background: #e3f9e5; border: 1px solid #a6d8aa; }
        .flash.error { background: #fdeceb; border-color: #e5a29c; }
        .pager { display: flex; gap: 10px; align-items: center; justify-content: flex-end; margin-top: 10px; color: #486581; }
        .muted { color: #829ab1; }
        .pill { padding: 1px 8px; border-radius: 10px; background: #e4ebf2; font-size: 12px; }
        .health { color: #d9e2ec; font-size: 12px; padding-right: 6px; }
        .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
    </style>
</head>
<body>
    <nav>
        @auth
            @can('products.view')<a href="/products" @class(['active' => request()->is('products*')])>Products</a>@endcan
            @can('categories.view')<a href="/categories" @class(['active' => request()->is('categories*')])>Categories</a>@endcan
            @can('customers.view')<a href="/customers" @class(['active' => request()->is('customers*')])>Customers</a>@endcan
            @can('orders.view')<a href="/orders" @class(['active' => request()->is('orders')])>Orders</a>@endcan
            @can('fullorders.view')<a href="/full/orders" @class(['active' => request()->is('full/*')])>Orders (full DB)</a>@endcan
            @can('docs.view')<a href="/about" @class(['active' => request()->is('about')])>About</a>@endcan
            @can('lab.view')<a href="/lab" @class(['active' => request()->is('lab')])>Query Lab</a>@endcan
        @endauth
        <span class="spacer"></span>
        @auth
            <livewire:connection-status />
            <span class="health" title="{{ auth()->user()->getRoleNames()->join(', ') }}">{{ auth()->user()->name }} · {{ auth()->user()->getRoleNames()->join(', ') ?: 'no role' }}</span>
            <form method="POST" action="/logout" style="margin:0">@csrf<button type="submit" style="background:transparent;color:#d9e2ec;border-color:#627d98">Sign out</button></form>
        @endauth
    </nav>
    <main>
        {{ $slot }}
    </main>
</body>
</html>
