<div>
    <style>
        .docs { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap: 20px; align-items: start; }
        .docs-toc { position: sticky; top: 12px; max-height: calc(100vh - 40px); overflow: auto; font-size: 13px; }
        .docs-toc a { display: block; color: var(--text-2); text-decoration: none; padding: 2px 0; }
        .docs-toc a:hover { color: #2f6fed; }
        .docs-toc a.l3 { padding-left: 14px; color: var(--muted); font-size: 12px; }
        .docs-body h1 { font-size: 24px; margin: 0 0 12px; }
        .docs-body h2 { font-size: 19px; margin: 28px 0 8px; padding-top: 6px; border-top: 1px solid var(--border); }
        .docs-body h3 { font-size: 15px; margin: 22px 0 6px; }
        .docs-body p, .docs-body li { max-width: 90ch; }
        .docs-body code { background: var(--surface-2); padding: 1px 5px; border-radius: 3px; font-size: 12.5px; }
        .docs-body pre { background: var(--surface-2); padding: 10px; border-radius: 4px; overflow: auto; }
        .docs-body pre code { background: none; padding: 0; }
        .docs-body table { margin: 10px 0; display: block; overflow-x: auto; }
        .docs-body th, .docs-body td { vertical-align: top; }
        @media (max-width: 900px) { .docs { grid-template-columns: 1fr; } .docs-toc { position: static; max-height: none; } }
    </style>

    <div class="bar">
        <h1 style="margin:0">About this lab</h1>
        <span class="muted">Live from <code>summary.md</code>@if ($updated), last changed {{ $updated }}@endif</span>
        <span class="grow"></span>
        @can('lab.view')<a class="btn" href="/lab">Open the Query Lab</a>@endcan
        <a class="btn" href="https://github.com/markjcorrigan/AdventureWorksSQLServerConnectorToLaravel13" target="_blank" rel="noopener">GitHub repository</a>
    </div>

    @if (! $exists)
        <div class="card muted">summary.md was not found in the project folder.</div>
    @else
        <div class="docs">
            <nav class="docs-toc card" aria-label="Contents">
                <strong>Contents</strong>
                @foreach ($toc as $t)
                    <a href="#{{ $t['id'] }}" class="l{{ $t['level'] }}">{{ \Illuminate\Support\Str::limit($t['title'], 48) }}</a>
                @endforeach
            </nav>
            <article class="docs-body card">{!! $html !!}</article>
        </div>
    @endif
</div>
