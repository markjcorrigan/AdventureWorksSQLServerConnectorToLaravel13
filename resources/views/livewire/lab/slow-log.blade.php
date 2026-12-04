<details class="card" style="margin-top:18px" open>
    <summary style="cursor:pointer;font-weight:600">
        Slow-query log
        <span class="pill">{{ count($rows) }} shown</span>
        <span class="muted" style="font-weight:400"> · statements of {{ $threshold }} ms or more, from every page and request</span>
    </summary>

    @unless ($enabled)
        <p class="flash error" style="margin-top:10px">The slow-query log is off. Set <code>SLOW_QUERY_LOG=true</code> in <code>.env</code> (and clear the config cache if you use one).</p>
    @endunless

    <div class="bar" style="margin:10px 0">
        <div>
            <label for="minms">Show at least</label>
            <select id="minms" wire:model.live="minMs">
                @foreach ([0 => 'everything logged', 50 => '50 ms', 100 => '100 ms', 250 => '250 ms', 1000 => '1 second'] as $v => $t)
                    <option value="{{ $v }}">{{ $t }}</option>
                @endforeach
            </select>
        </div>
        <div style="align-self:flex-end">
            <button wire:click="$refresh">Refresh</button>
            <button class="danger" wire:click="clear" wire:confirm="Clear the slow-query log?">Clear</button>
        </div>
        <span class="muted" style="align-self:flex-end">Newest first, last 50. Bindings are shown in clear text.</span>
    </div>

    @if ($rows)
        <div style="overflow:auto">
            <table>
                <thead><tr><th>When</th><th class="num">ms</th><th>Connection</th><th>From</th><th>SQL</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td style="white-space:nowrap">{{ $r['at'] }}</td>
                            <td class="num"><strong>{{ number_format($r['ms'], 1) }}</strong></td>
                            <td>{{ $r['connection'] }}</td>
                            <td>{{ $r['where'] }}</td>
                            <td>
                                <details>
                                    <summary style="cursor:pointer">{{ \Illuminate\Support\Str::limit($r['sql'], 90) }}</summary>
                                    <pre style="white-space:pre-wrap;background:var(--surface-2);padding:8px;border-radius:4px;margin:6px 0 0">{{ $r['sql'] }}@if ($r['bindings'] !== '[]')

Bindings: {{ $r['bindings'] }}@endif</pre>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="muted">Nothing logged yet. Run a query above (try the report or the 1-second wait) and press Refresh.</p>
    @endif
</details>
