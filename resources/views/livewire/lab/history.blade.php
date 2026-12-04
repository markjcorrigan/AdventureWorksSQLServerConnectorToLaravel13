<details class="card" style="margin-top:18px" open>
    <summary style="cursor:pointer;font-weight:600">
        Query history
        <span class="pill">{{ $stats['total'] }} runs</span>
        <span class="muted" style="font-weight:400"> · {{ $stats['failed'] }} failed @if ($stats['slowest']) · slowest: {{ $stats['slowest']->label }} ({{ $stats['slowest']->median_ms }} ms)@endif</span>
    </summary>

    <div class="bar" style="margin:10px 0">
        <div>
            <label for="hshow">Show</label>
            <select id="hshow" wire:model.live="show">
                <option value="all">Everything</option>
                <option value="runs">Timed runs only</option>
                <option value="plans">Plan requests only</option>
                <option value="failed">Failures only</option>
            </select>
        </div>
        <div>
            <label for="honly">Query</label>
            <select id="honly" wire:model.live="only">
                <option value="">All queries</option>
                @foreach ($keys as $k)<option value="{{ $k->query_key }}">{{ $k->label }}</option>@endforeach
            </select>
        </div>
        <div style="align-self:flex-end">
            <button class="danger" wire:click="clear" wire:confirm="Clear the whole history?">Clear history</button>
        </div>
        <span class="muted" style="align-self:flex-end">Newest first, last 40 shown; the newest 500 are kept.</span>
    </div>

    @if ($rows->isNotEmpty())
        <div style="overflow:auto">
            <table>
                <thead><tr><th>When</th><th>Query</th><th>What</th><th class="num">ms</th><th class="num">vs previous</th><th class="num">Rows</th><th class="num">Reads</th><th>Result</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td style="white-space:nowrap">{{ $r->created_at->format('H:i:s') }}<br><span class="muted" style="font-size:12px">{{ $r->user?->name }}</span></td>
                            <td>{{ $r->label }}<br><span class="muted" style="font-size:12px">{{ $r->connection }}</span></td>
                            <td>{{ $r->kind === 'run' ? ($r->times > 1 ? 'median of '.$r->times : 'run once') : $r->kind.' plan' }}</td>
                            <td class="num">
                                @if ($r->median_ms !== null)
                                    <strong>{{ $r->median_ms }}</strong>
                                    @if ($r->p95_ms !== null && $r->times > 1)<br><span class="muted" style="font-size:12px">p95 {{ $r->p95_ms }}</span>@endif
                                @elseif ($r->plan_cost !== null)
                                    <span class="muted" title="plan cost">cost {{ number_format($r->plan_cost, 4) }}</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="num">
                                @if (isset($deltas[$r->id]))
                                    <span style="color:{{ $deltas[$r->id] > 20 ? 'var(--err)' : ($deltas[$r->id] < -20 ? 'var(--good)' : 'var(--muted)') }}">{{ $deltas[$r->id] > 0 ? '+' : '' }}{{ $deltas[$r->id] }}%</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="num">{{ $r->row_count === null ? '-' : number_format($r->row_count) }}</td>
                            <td class="num">{{ $r->reads === null ? '-' : number_format($r->reads) }}</td>
                            <td>
                                @if ($r->ok && ! $r->error)
                                    <span class="pill" style="background:var(--ok-pill)">ok</span>
                                @elseif ($r->ok)
                                    <span class="pill" title="{{ $r->error }}" style="background:var(--ok-bg)">failed as expected</span>
                                @else
                                    <span class="pill" title="{{ $r->error }}" style="background:var(--err-bg)">failed</span>
                                @endif
                            </td>
                            <td><button wire:click="rerun('{{ $r->query_key }}')" title="Select this query and run it once">Re-run</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted" style="font-size:12px;margin:6px 0 0">"vs previous" compares with the last successful timed run of the same query: red is more than 20% slower, green more than 20% faster. Differences on very fast queries are mostly noise; use "Run 10 times" for steadier numbers.</p>
    @else
        <p class="muted">Nothing here yet. Run a query above and it is recorded.</p>
    @endif
</details>
