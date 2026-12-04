<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'AdventureWorksLT' }} Â· SQL Server Lab</title>
    <script>
        // Theme: saved choice, otherwise the system setting. Set before the page paints so there is no flash.
        (function () {
            var saved = null;
            try { saved = localStorage.getItem('lab-theme'); } catch (e) {}
            var dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    <style>
        :root {
            color-scheme: light;
            --bg: #f4f6f8; --surface: #fff; --surface-2: #f0f4f8; --text: #1f2933; --text-2: #486581; --muted: #829ab1;
            --border: #d9e2ec; --border-soft: #e4ebf2; --input-border: #bcccdc; --btn-border: #829ab1; --btn-hover: #e4ebf2;
            --nav: #243b53; --nav-hover: #334e68; --nav-text: #d9e2ec; --nav-active-bg: #f4f6f8; --nav-active-text: #243b53; --nav-line: #627d98;
            --accent: #2f6fed; --accent-hover: #2559c4; --focus: #9fb3c8;
            --err: #b42318; --err-bg: #fdeceb; --err-border: #e5a29c;
            --ok-bg: #e3f9e5; --ok-border: #a6d8aa; --ok-pill: #d3f9d8; --good: #067647;
            --warn: #b54708; --warn-bg: #fff7e6; --warn-pill: #ffe8cc; --hl: #eef4ff;
        }
        :root[data-theme="dark"] {
            color-scheme: dark;
            --bg: #0f1720; --surface: #17212b; --surface-2: #1f2c38; --text: #e4ebf2; --text-2: #9fb3c8; --muted: #8497aa;
            --border: #2c3b4a; --border-soft: #2a3a49; --input-border: #3b4d5f; --btn-border: #4a5f73; --btn-hover: #263544;
            --nav: #0b1119; --nav-hover: #1a2633; --nav-text: #c5d3e0; --nav-active-bg: #0f1720; --nav-active-text: #e4ebf2; --nav-line: #4a5f73;
            --accent: #6f9bf5; --accent-hover: #8fb2f8; --focus: #4a6a8a;
            --err: #ff8a80; --err-bg: #3a1a1a; --err-border: #7a3a37;
            --ok-bg: #16301c; --ok-border: #2f6b3a; --ok-pill: #1c4a28; --good: #4cc38a;
            --warn: #ffb454; --warn-bg: #3a2d12; --warn-pill: #4a3a14; --hl: #1a2a44;
        }
        * { box-sizing: border-box; }
        body { font: 14px/1.45 system-ui, Segoe UI, Arial, sans-serif; margin: 0; color: var(--text); background: var(--bg); }
        nav { background: var(--nav); padding: 0 20px; display: flex; align-items: center; gap: 4px; }
        nav a { color: var(--nav-text); text-decoration: none; padding: 12px 14px; }
        nav a:hover { background: var(--nav-hover); }
        nav a.active { background: var(--nav-active-bg); color: var(--nav-active-text); font-weight: 600; }
        nav .spacer { flex: 1; }
        nav .navbtn { background: transparent; color: var(--nav-text); border-color: var(--nav-line); margin-left: 6px; }
        nav .navbtn:hover { background: var(--nav-hover); }
        main { max-width: 1200px; margin: 20px auto; padding: 0 20px; }
        h1 { font-size: 22px; margin: 0 0 14px; }
        .bar { display: flex; gap: 10px; align-items: center; margin-bottom: 12px; flex-wrap: wrap; }
        .bar .grow { flex: 1; }
        input, select, textarea { font: inherit; padding: 6px 8px; border: 1px solid var(--input-border); border-radius: 4px; background: var(--surface); color: var(--text); }
        input:focus, select:focus { outline: 2px solid var(--focus); }
        label { display: block; font-weight: 600; font-size: 12px; margin-bottom: 3px; color: var(--text-2); }
        button, .btn { font: inherit; padding: 6px 12px; border: 1px solid var(--btn-border); border-radius: 4px; background: var(--surface); cursor: pointer; color: var(--text); text-decoration: none; display: inline-block; }
        button:hover, .btn:hover { background: var(--btn-hover); }
        button:disabled { opacity: .5; cursor: not-allowed; }
        .primary { background: #2f6fed; border-color: #2f6fed; color: #fff; }
        .primary:hover { background: #2559c4; }
        .danger { color: var(--err); border-color: var(--err-border); }
        .danger:hover { background: var(--err-bg); }
        table { width: 100%; border-collapse: collapse; background: var(--surface); border: 1px solid var(--border); }
        th, td { padding: 7px 10px; text-align: left; border-bottom: 1px solid var(--border-soft); }
        th { background: var(--surface-2); font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--text-2); white-space: nowrap; }
        th button { all: unset; cursor: pointer; }
        td.num, th.num { text-align: right; }
        td.actions { white-space: nowrap; text-align: right; }
        .card { background: var(--surface); border: 1px solid var(--border); border-radius: 6px; padding: 16px; margin-bottom: 14px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
        .grid input, .grid select { width: 100%; }
        .err { color: var(--err); font-size: 12px; margin-top: 2px; }
        .flash { padding: 9px 12px; border-radius: 4px; margin-bottom: 12px; background: var(--ok-bg); border: 1px solid var(--ok-border); }
        .flash.error { background: var(--err-bg); border-color: var(--err-border); }
        .pager { display: flex; gap: 10px; align-items: center; justify-content: flex-end; margin-top: 10px; color: var(--text-2); }
        .muted { color: var(--muted); }
        .pill { padding: 1px 8px; border-radius: 10px; background: var(--border-soft); font-size: 12px; }
        .health { color: var(--nav-text); font-size: 12px; padding-right: 6px; }
        .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
        code { background: var(--surface-2); padding: 1px 5px; border-radius: 3px; }
        pre { background: var(--surface-2); }
        a { color: var(--accent); }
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
            @can('users.view')<a href="/users" @class(['active' => request()->is('users')])>Users</a>@endcan
            @can('docs.view')<a href="/about" @class(['active' => request()->is('about')])>About</a>@endcan
            @can('lab.view')<a href="/lab" @class(['active' => request()->is('lab')])>Query Lab</a>@endcan
        @endauth
        <span class="spacer"></span>
        <button type="button" id="theme-toggle" class="navbtn" aria-pressed="false" title="Switch between light and dark">Dark mode</button>
        @auth
            <livewire:connection-status />
            <span class="health" title="{{ auth()->user()->getRoleNames()->join(', ') }}">{{ auth()->user()->name }} · {{ auth()->user()->getRoleNames()->join(', ') ?: 'no role' }}</span>
            <form method="POST" action="/logout" style="margin:0">@csrf<button type="submit" class="navbtn">Sign out</button></form>
        @endauth
    </nav>
    <main>
        {{ $slot }}
    </main>
    <script>
        (function () {
            var btn = document.getElementById('theme-toggle');
            function show() {
                var dark = document.documentElement.dataset.theme === 'dark';
                btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
                btn.textContent = dark ? '\u2600 Light mode' : '\u263E Dark mode';
            }
            btn.addEventListener('click', function () {
                var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
                document.documentElement.dataset.theme = next;
                try { localStorage.setItem('lab-theme', next); } catch (e) {}
                show();
            });
            // Follow the system setting until a choice has been saved.
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
                var saved = null;
                try { saved = localStorage.getItem('lab-theme'); } catch (x) {}
                if (!saved) { document.documentElement.dataset.theme = e.matches ? 'dark' : 'light'; show(); }
            });
            show();
        })();
    </script>
</body>
</html>
