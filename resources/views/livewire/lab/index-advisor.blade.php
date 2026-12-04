<details class="card" style="margin-top:18px" open>
    <summary style="cursor:pointer;font-weight:600">
        Missing-index advisor
        <span class="pill">{{ count($suggestions) }} suggestions</span>
        <span class="muted" style="font-weight:400"> · what SQL Server's optimizer has asked for since the server last restarted</span>
    </summary>

    @if ($error)<div class="flash error" style="margin-top:10px">{{ $error }}</div>@endif
    @if ($note)<div class="flash" style="margin-top:10px">{{ $note }}</div>@endif

    <h3 style="font-size:14px;margin:14px 0 4px">1. Suggestions from the server</h3>
    <p class="muted" style="margin:0 0 8px">Every time the optimizer picks a plan that would have been much cheaper with an index, it records the index it wished for. Ranked by estimated total saving (cost x impact x number of uses). These are hints, not orders: check for overlap with existing indexes and remember every index slows writes and takes space.</p>
    <div class="bar" style="margin:6px 0">
        <div>
            <label for="advdb">Database</label>
            <select id="advdb" wire:model.live="database">
                @foreach ($dbs as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach
                <option value="all">All lab databases</option>
            </select>
        </div>
        <div style="align-self:flex-end">
            <button wire:click="sampleWorkload" wire:loading.attr="disabled" title="Runs 4 queries that have no supporting index, 3 times each">Run a sample workload</button>
            <button wire:click="$refresh">Refresh</button>
            <span wire:loading wire:target="sampleWorkload" class="muted">running...</span>
        </div>
    </div>

    @if ($suggestions)
        <div style="overflow:auto">
            <table>
                <thead><tr><th>Table</th><th>Key columns</th><th>Included</th><th class="num">Uses</th><th class="num">Avg cost</th><th class="num">Impact</th><th>Last used</th></tr></thead>
                <tbody>
                    @foreach ($suggestions as $s)
                        <tr>
                            <td>{{ $s['table'] }}@if ($database === 'all')<br><span class="muted" style="font-size:12px">{{ $s['db'] }}</span>@endif</td>
                            <td>
                                {{ collect([$s['equality_columns'], $s['inequality_columns']])->filter()->implode(', ') }}
                                <br><span class="muted" style="font-size:12px">{{ $s['equality_columns'] ? 'equality' : '' }}{{ $s['equality_columns'] && $s['inequality_columns'] ? ' then ' : '' }}{{ $s['inequality_columns'] ? 'range' : '' }}</span>
                            </td>
                            <td>{{ $s['included_columns'] }}</td>
                            <td class="num">{{ number_format($s['user_seeks'] + $s['user_scans']) }}</td>
                            <td class="num">{{ number_format($s['avg_total_user_cost'], 3) }}</td>
                            <td class="num"><strong>{{ number_format($s['avg_user_impact'], 0) }}%</strong></td>
                            <td style="white-space:nowrap">{{ \Illuminate\Support\Str::of((string) $s['last_user_seek'])->limit(19, '') }}</td>
                        </tr>
                        <tr><td colspan="7" style="padding-top:0">
                            <details><summary class="muted" style="cursor:pointer;font-size:12px">CREATE INDEX statement (for reading only; this page does not run it)</summary>
                            <pre style="white-space:pre-wrap;background:var(--surface-2);padding:8px;border-radius:4px;margin:6px 0 0">{{ $s['create'] }}</pre></details>
                        </td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted" style="font-size:12px;margin:6px 0 0">Impact is the optimizer's estimate of how much cheaper the average query would be. The list is cleared when SQL Server restarts and holds at most 500 entries. It ignores existing similar indexes, so consolidate before creating.</p>
    @else
        <p class="muted">No suggestions recorded for this selection. Press "Run a sample workload", or use the lab queries (try the order-number search).</p>
    @endif

    <h3 style="font-size:14px;margin:18px 0 4px">2. Try it: before and after on a 200,000 row table</h3>
    <p class="muted" style="margin:0 0 8px">Table <code>lab.IndexDemo</code> has no index on <code>customer_id</code>. The query below has to read every row. Measure it, create the index the advisor would suggest, measure again, then drop the index to reset. Only this lab table can be changed.</p>
    <pre style="white-space:pre-wrap;background:var(--surface-2);padding:8px;border-radius:4px;margin:0 0 8px">{{ $demoSql }}   -- customer_id = 4242

CREATE NONCLUSTERED INDEX IX_IndexDemo_customer ON lab.IndexDemo (customer_id) INCLUDE (status, amount)</pre>
    <div class="bar" style="margin:6px 0">
        <button class="primary" wire:click="measure" wire:loading.attr="disabled">1. Measure query</button>
        <button wire:click="createIndex" wire:loading.attr="disabled" @disabled($indexExists)>2. Create the index</button>
        <button wire:click="measure" wire:loading.attr="disabled">3. Measure again</button>
        <button class="danger" wire:click="dropIndex" wire:loading.attr="disabled" @disabled(! $indexExists)>Drop the index</button>
        <span class="pill" style="background:{{ $indexExists ? 'var(--ok-pill)' : 'var(--border-soft)' }}">index {{ $indexExists ? 'exists' : 'not created' }}</span>
        <span wire:loading class="muted">working...</span>
    </div>

    @if ($history)
        <table>
            <thead><tr><th>Time</th><th>State</th><th>Plan operator</th><th class="num">Rows out of operator</th><th class="num">Logical reads</th><th class="num">Median ms (5 runs)</th><th class="num">Plan cost</th></tr></thead>
            <tbody>
                @foreach (array_reverse($history) as $h)
                    <tr>
                        <td>{{ $h['at'] }}</td>
                        <td><span class="pill" style="background:{{ $h['state'] === 'with index' ? 'var(--ok-pill)' : 'var(--err-bg)' }}">{{ $h['state'] }}</span></td>
                        <td>{{ $h['operator'] }}</td>
                        <td class="num">{{ $h['rows_read'] === null ? '-' : number_format($h['rows_read']) }}</td>
                        <td class="num"><strong>{{ number_format($h['reads']) }}</strong></td>
                        <td class="num">{{ $h['median_ms'] }}</td>
                        <td class="num">{{ $h['cost'] }}</td>
                    </tr>
                    @if ($h['missing'])
                        <tr><td colspan="7" style="padding-top:0"><span class="muted" style="font-size:12px">The plan itself asked for an index ({{ $h['missing']['impact'] }}% impact):</span>
                            <pre style="white-space:pre-wrap;background:var(--warn-bg);padding:8px;border-radius:4px;margin:4px 0 0">{{ $h['missing']['create'] }}</pre></td></tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @endif
</details>
