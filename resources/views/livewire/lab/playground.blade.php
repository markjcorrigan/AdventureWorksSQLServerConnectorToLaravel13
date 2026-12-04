<div>
    <h1>Query Lab</h1>

    <div class="card">
        <div class="bar" style="margin:0">
            <div class="grow">
                <label for="q">Pick a query</label>
                <select id="q" wire:model.live="query" style="width:100%">
                    @foreach ($groups as $group => $items)
                        <optgroup label="{{ $group }}">
                            @foreach ($items as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div style="align-self:flex-end">
                <button class="primary" wire:click="run(1)" wire:loading.attr="disabled">Run once</button>
                <button wire:click="run(10)" wire:loading.attr="disabled" title="Runs the query 10 times and shows min, median, p95 and max">Run 10 times</button>
                <button wire:click="showPlan('estimated')" wire:loading.attr="disabled" title="Shows how SQL Server would run the query, without running it">Estimated plan</button>
                <button wire:click="showPlan('actual')" wire:loading.attr="disabled" title="Runs the query once and shows the plan with real row counts (writes are rolled back)">Actual plan</button>
                <span wire:loading class="muted">running...</span>
            </div>
        </div>
    </div>

    @if ($plan)
        <details class="card" open>
            <summary style="cursor:pointer;font-weight:600">
                Query plan ({{ $plan['mode'] ?? 'n/a' }}): {{ $plan['label'] }}
                @isset($plan['cost'])<span class="pill">cost {{ number_format($plan['cost'], 4) }}</span>@endisset
                <span class="muted" style="font-weight:400"> · {{ $plan['conn'] }} · {{ $plan['at'] }}</span>
            </summary>

            @if (isset($plan['unsupported']))
                <p class="muted" style="margin:10px 0 0">{{ $plan['unsupported'] }}</p>
            @elseif (isset($plan['error']))
                <div class="flash error" style="margin-top:10px"><strong>{{ $plan['error']['friendly'] }}</strong><br><span class="muted" style="font-size:12px">{{ $plan['error']['raw'] }}</span></div>
            @else
                <p class="muted" style="margin:10px 0">
                    @if ($plan['mode'] === 'estimated')
                        Estimated plan: the query was compiled but <strong>not run</strong>. Row counts are SQL Server's guesses from its statistics.@if ($plan['literals'] ?? false) Parameters were written into the SQL as literal values for this view.@endif
                    @else
                        Actual plan: the query ran once ({{ number_format($plan['result_rows']) }} rows returned). "Actual rows" are real; compare them with the estimates.
                    @endif
                    Read it from the top; each indented line feeds the one above it. Cost is SQL Server's own unit, useful only to compare operators within a plan.
                </p>

                @foreach ($plan['warnings'] as $w)
                    <div class="flash error" style="margin:0 0 6px">{{ $w }}</div>
                @endforeach

                <div style="overflow:auto">
                    <table>
                        <thead><tr><th>Operator</th><th>Object</th><th class="num">Est. rows</th><th class="num">Actual rows</th><th style="width:220px">Share of cost</th></tr></thead>
                        <tbody>
                            @foreach ($plan['ops'] as $o)
                                <tr>
                                    <td style="white-space:nowrap;padding-left:{{ 10 + $o['depth'] * 18 }}px">
                                        @if ($o['depth'] > 0)<span class="muted">&#8627;</span> @endif
                                        <strong @style(['color:var(--warn)' => str_contains($o['physical'], 'Scan') && $o['physical'] !== 'Constant Scan'])>{{ $o['physical'] }}</strong>
                                        @if ($o['logical'] !== $o['physical'])<span class="muted">({{ $o['logical'] }})</span>@endif
                                    </td>
                                    <td>{{ $o['object'] }}</td>
                                    <td class="num">{{ number_format($o['est_rows'], $o['est_rows'] < 10 ? 2 : 0) }}</td>
                                    <td class="num">{{ $o['actual_rows'] === null ? '-' : number_format($o['actual_rows']) }}</td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:6px">
                                            <div style="flex:1;height:12px;background:var(--surface-2);border-radius:3px;overflow:hidden"><div style="width:{{ $o['pct'] }}%;height:100%;background:#2f6fed"></div></div>
                                            <span style="width:44px;font-size:12px;text-align:right">{{ $o['pct'] }}%</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted" style="margin:6px 0 0;font-size:12px">Orange operators are scans (whole table or index). Share of cost is each operator's own cost, not its subtree.</p>

                @if ($plan['hints'])
                    <h3 style="font-size:14px;margin:14px 0 4px">What it means</h3>
                    <ul style="margin:0;padding-left:20px">
                        @foreach ($plan['hints'] as $h)<li>{{ $h }}</li>@endforeach
                    </ul>
                @endif

                <details style="margin-top:10px">
                    <summary style="cursor:pointer">Raw plan XML (save as .sqlplan to open in SSMS)</summary>
                    <pre style="white-space:pre-wrap;word-break:break-all;background:var(--surface-2);padding:10px;border-radius:4px;margin:8px 0 0;max-height:300px;overflow:auto">{{ $plan['xml'] }}</pre>
                </details>
            @endif
        </details>
    @endif

    @if ($result)
        <details class="card" open>
            <summary style="cursor:pointer;font-weight:600">
                Performance: {{ $result['label'] }}
                @if ($result['error'])
                    <span class="pill" style="background:{{ $result['expect_error'] ? 'var(--ok-bg)' : 'var(--err-bg)' }}">{{ $result['expect_error'] ? 'failed as expected' : 'failed' }}</span>
                @else
                    <span class="pill">{{ $result['median'] }} ms{{ $result['times'] > 1 ? ' median' : '' }}</span>
                @endif
                <span class="muted" style="font-weight:400"> · {{ $result['conn'] }} · {{ $result['at'] }}</span>
            </summary>

            <p style="margin:10px 0">{{ $result['note'] }}</p>

            @if ($result['error'])
                <div class="flash error"><strong>{{ $result['error']['friendly'] }}</strong><br><span class="muted" style="font-size:12px">{{ $result['error']['raw'] }}</span></div>
                <p class="muted" style="margin:6px 0">Failed after {{ $result['elapsed'] }} ms · connection attempts: {{ $result['tries'] }}</p>
            @else
                <div class="grid" style="margin:10px 0">
                    @if ($result['times'] > 1)
                        @foreach (['first_ms' => 'First run (ms)', 'min' => 'Fastest (ms)', 'median' => 'Median (ms)', 'p95' => 'p95 (ms)', 'max' => 'Slowest (ms)', 'avg' => 'Average (ms)'] as $k => $t)
                            <div><label>{{ $t }}</label><strong>{{ $result[$k] }}</strong></div>
                        @endforeach
                    @else
                        <div><label>Total time (ms)</label><strong>{{ $result['median'] }}</strong></div>
                    @endif
                    <div><label>SQL time (ms, last run)</label><strong>{{ $result['sql_ms'] }}</strong></div>
                    <div><label>Rows returned</label><strong>{{ number_format($result['row_count']) }}</strong></div>
                    <div><label>Statements</label><strong>{{ $result['statements'] }}</strong></div>
                    <div><label>Logical reads (pages)</label><strong>{{ $result['reads'] === null ? 'n/a' : number_format($result['reads']) }}</strong></div>
                    <div><label>Server CPU (ms)</label><strong>{{ $result['cpu'] ?? 'n/a' }}</strong></div>
                    <div><label>PHP memory (KB)</label><strong>{{ number_format(($result['memory'] ?? 0) / 1024) }}</strong></div>
                    <div><label>Connection attempts</label><strong>{{ $result['tries'] }}</strong></div>
                </div>

                @php $scale = max(1, max(array_column($result['runs'], 'total'))); @endphp
                <div style="margin:14px 0 4px">
                    <label>Timing breakdown per run{{ $result['times'] > 1 ? ' (bars are runs 1 to '.$result['times'].')' : '' }}</label>
                    <div style="display:flex;gap:16px;font-size:12px;margin:2px 0 8px">
                        <span><span class="dot" style="background:#2f6fed"></span>SQL Server time</span>
                        <span><span class="dot" style="background:var(--input-border)"></span>Other: PHP, connect, binding, fetching rows, other sessions, waiting</span>
                    </div>
                    @foreach ($result['runs'] as $i => $run)
                        @php $other = max(0, $run['total'] - $run['sql']); @endphp
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px" title="Run {{ $i + 1 }}: {{ $run['total'] }} ms total, {{ $run['sql'] }} ms SQL, {{ round($other, 1) }} ms other">
                            <span class="muted" style="width:46px;font-size:12px">{{ $result['times'] > 1 ? 'Run '.($i + 1) : 'Run' }}</span>
                            <div style="flex:1;display:flex;height:18px;background:var(--surface-2);border-radius:3px;overflow:hidden">
                                <div style="width:{{ $run['sql'] / $scale * 100 }}%;background:#2f6fed"></div>
                                <div style="width:{{ $other / $scale * 100 }}%;background:var(--input-border)"></div>
                            </div>
                            <span style="width:150px;font-size:12px">{{ $run['total'] }} ms <span class="muted">({{ $run['sql'] }} SQL)</span></span>
                        </div>
                    @endforeach
                    <p class="muted" style="margin:4px 0 0;font-size:12px">All bars use the same scale. A long grey part means the time went into PHP or waiting, not into the query itself.</p>
                </div>
                <p class="muted" style="margin:6px 0">The first query on a fresh connection also pays the connect and login cost, so run twice or use 'Run 10 times' to see steady state. Total = SQL time plus PHP overhead (connect, bind, fetch, objects). Logical reads are 8 KB pages touched: the best measure of query cost, independent of machine load.{{ $result['write'] ? ' This query ran in a transaction that was rolled back.' : '' }}</p>
            @endif

            <details style="margin-top:8px">
                <summary style="cursor:pointer">SQL and bindings</summary>
                <pre style="white-space:pre-wrap;background:var(--surface-2);padding:10px;border-radius:4px;margin:8px 0 0">{{ $result['sql'] }}@if ($result['bindings'])

Bindings: {{ json_encode($result['bindings'], JSON_UNESCAPED_UNICODE) }}@endif</pre>
            </details>
        </details>

        @unless ($result['error'])
            <h2 style="font-size:16px;margin:16px 0 8px">Result: {{ $result['label'] }} <span class="muted">(showing {{ count($result['rows']) }} of {{ number_format($result['row_count']) }})</span>
                @if ($result['row_count'] > 0)
                    <button wire:click="exportCsv" wire:loading.attr="disabled" style="margin-left:10px;font-size:13px" title="Downloads every row of this result as a CSV file (up to 100,000 rows)">Download CSV ({{ number_format(min($result['row_count'], \App\Lab\CsvExport::MAX_ROWS)) }} rows)</button>
                @endif
            </h2>
            @if ($result['rows'])
                <div style="overflow:auto">
                    <table>
                        <thead><tr>@foreach ($result['columns'] as $col)<th>{{ $col }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($result['rows'] as $row)
                                <tr>@foreach ($row as $v)<td>{{ is_null($v) ? 'NULL' : $v }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="card muted">No rows.</div>
            @endif
        @endunless
    @endif

    <livewire:lab.compare />

    <livewire:lab.history />

    <livewire:lab.index-advisor />

    <livewire:lab.pool />

    <livewire:lab.slow-log />

    <details class="card" style="margin-top:18px">
        <summary style="cursor:pointer;font-weight:600">Load-test results (Phase 7): requests per second</summary>
        <p class="muted">Apache with 64 threads, cached config, same machine as SQL Server. 0% failed requests in every row. Higher is better; flat numbers between 16 and 64 users mean saturation.</p>
        <table>
            <thead><tr><th>Endpoint</th><th class="num">1 user</th><th class="num">16 users</th><th class="num">64 users</th></tr></thead>
            <tbody>
                @foreach ($benchmarks as [$name, $a, $b, $c])
                    <tr><td>{{ $name }}</td><td class="num">{{ $a }}</td><td class="num">{{ number_format($b) }}</td><td class="num">{{ number_format($c) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted">Chaos run (all sessions killed every second): plain 0.43% failed, with retry wrapper 0.03%. Test suite: 137 tests, 511 assertions, all passing. Full details are in <code>summary.md</code>.</p>
    </details>
</div>
