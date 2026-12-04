<details class="card" style="margin-top:18px" open>
    <summary style="cursor:pointer;font-weight:600">
        Compare two queries
        <span class="muted" style="font-weight:400"> · same conditions, alternating runs, one warm-up each</span>
    </summary>

    <div class="bar" style="margin:10px 0">
        <div>
            <label for="cmppreset">Ready-made comparison</label>
            <select id="cmppreset" wire:change="preset($event.target.value)">
                <option value="">Choose...</option>
                @foreach ($presets as $k => $p)<option value="{{ $k }}">{{ $p[0] }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="bar" style="margin:6px 0">
        @foreach (['a' => 'Query A', 'b' => 'Query B'] as $side => $title)
            <div class="grow">
                <label for="cmp{{ $side }}">{{ $title }}</label>
                <select id="cmp{{ $side }}" wire:model="{{ $side }}" style="width:100%">
                    @foreach ($groups as $group => $items)
                        <optgroup label="{{ $group }}">
                            @foreach ($items as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div>
            <label for="cmptimes">Runs each</label>
            <select id="cmptimes" wire:model="times"><option value="5">5</option><option value="10">10</option><option value="20">20</option></select>
        </div>
        <div style="align-self:flex-end">
            <button class="primary" wire:click="compare" wire:loading.attr="disabled">Compare</button>
            <span wire:loading wire:target="compare" class="muted">running...</span>
        </div>
    </div>

    @if ($result)
        @if (isset($result['error']))
            <div class="flash error">{{ $result['error'] }}</div>
        @else
            @php
                $colors = ['a' => '#2f6fed', 'b' => '#e8590c'];
                $metrics = [
                    ['Median time (ms)', 'median', 2], ['Fastest (ms)', 'min', 2], ['p95 (ms)', 'p95', 2], ['SQL time (ms, average)', 'sql_ms', 2],
                    ['Logical reads', 'reads', 0], ['Server CPU (ms)', 'cpu', 0], ['Rows returned', 'rows', 0],
                ];
            @endphp

            <div style="margin:8px 0 12px">
                @foreach ($result['verdict'] as $v)
                    <div style="margin-bottom:3px">
                        @if ($v['winner'])
                            <span class="dot" style="background:{{ $colors[$v['winner']] }}"></span>
                            <strong>{{ $v['winner'] === 'a' ? 'A' : 'B' }}</strong> uses {{ $v['ratio'] }}x less {{ $v['metric'] }} than {{ $v['winner'] === 'a' ? 'B' : 'A' }}.
                        @else
                            <span class="dot" style="background:var(--input-border)"></span>About the same {{ $v['metric'] }} (within 10%).
                        @endif
                    </div>
                @endforeach
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Measure ({{ $result['times'] }} runs each)</th>
                        <th class="num"><span class="dot" style="background:{{ $colors['a'] }}"></span>A: {{ \Illuminate\Support\Str::limit($result['a']['label'], 34) }}</th>
                        <th class="num"><span class="dot" style="background:{{ $colors['b'] }}"></span>B: {{ \Illuminate\Support\Str::limit($result['b']['label'], 34) }}</th>
                        <th style="width:240px">Relative size</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($metrics as [$title, $k, $dec])
                        @php
                            $x = $result['a'][$k]; $y = $result['b'][$k];
                            $max = max((float) $x, (float) $y, 0.0001);
                        @endphp
                        <tr>
                            <td>{{ $title }}</td>
                            <td class="num">{{ $x === null ? 'n/a' : number_format($x, $dec) }}</td>
                            <td class="num">{{ $y === null ? 'n/a' : number_format($y, $dec) }}</td>
                            <td>
                                @if ($x !== null && $y !== null)
                                    @foreach (['a' => $x, 'b' => $y] as $s => $val)
                                        <div style="height:9px;margin:2px 0;background:var(--surface-2);border-radius:3px;overflow:hidden"><div style="width:{{ max(1, $val / $max * 100) }}%;height:100%;background:{{ $colors[$s] }}"></div></div>
                                    @endforeach
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    <tr>
                        <td>Plan (estimated)</td>
                        @foreach (['a', 'b'] as $s)
                            <td class="num" style="font-size:12px">
                                @if ($result[$s]['plan'])
                                    {{ implode(' > ', $result[$s]['plan']['ops']) }}<br>
                                    <span class="muted">cost {{ number_format($result[$s]['plan']['cost'], 4) }}</span>
                                    @if ($result[$s]['plan']['scan'])<span class="pill" style="background:var(--warn-pill)">scan</span>@endif
                                @else n/a @endif
                            </td>
                        @endforeach
                        <td></td>
                    </tr>
                </tbody>
            </table>

            <h3 style="font-size:14px;margin:14px 0 4px">Every run, in the order measured</h3>
            @php $top = max(1, max(max($result['a']['runs']), max($result['b']['runs']))); @endphp
            <div style="display:flex;gap:24px;flex-wrap:wrap">
                @foreach (['a', 'b'] as $s)
                    <div style="flex:1;min-width:260px">
                        <div style="font-size:12px;margin-bottom:4px"><span class="dot" style="background:{{ $colors[$s] }}"></span>{{ strtoupper($s) }}: {{ $result[$s]['label'] }}</div>
                        <div style="display:flex;align-items:flex-end;gap:3px;height:60px">
                            @foreach ($result[$s]['runs'] as $i => $ms)
                                <div title="Run {{ $i + 1 }}: {{ $ms }} ms" style="flex:1;max-width:28px;height:{{ max(2, $ms / $top * 100) }}%;background:{{ $colors[$s] }};border-radius:2px 2px 0 0"></div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="muted" style="font-size:12px;margin:8px 0 0">Both charts use the same scale. Tall isolated bars are noise (garbage collection, other processes); the median ignores them. Reads and CPU are measured per run on the server and are steadier than time. Queries return different data, so rows differ on purpose.@if ($result['a']['write'] || $result['b']['write']) Writes ran inside a transaction that was rolled back.@endif</p>
        @endif
    @endif
</details>
