<details class="card" style="margin-top:18px" open @if ($poll) wire:poll.3s @endif>
    <summary style="cursor:pointer;font-weight:600">
        Connection pool
        <span class="pill">{{ $summary['total'] }} sessions</span>
        <span class="muted" style="font-weight:400"> · {{ $summary['running'] }} running · {{ $summary['idle'] }} idle (pooled or waiting)</span>
    </summary>

    <p class="muted" style="margin:10px 0">
        ODBC pooling lives inside the driver: when PHP closes a connection the driver keeps the SQL Server session open for reuse (about 60 s), so a "closed" connection still shows here as an idle session. PHP cannot list the pool itself, so this view reads the sessions from the server.
        Each PHP process (and Apache thread) has its own pool, so the session count grows with concurrency, not with requests.
    </p>

    @if ($error)
        <div class="flash error">{{ $error }}</div>
    @elseif (! $allowed)
        <div class="flash error">Only this page's own session is visible. Grant the login the server permission to see the others: <code>GRANT VIEW SERVER STATE TO laravel_user;</code> (see <code>scripts/lab-scratch.sql</code>).</div>
    @endif

    <div class="grid" style="margin:10px 0">
        <div><label>Sessions (lab logins)</label><strong>{{ $summary['total'] }}</strong></div>
        <div><label>Running now</label><strong>{{ $summary['running'] }}</strong></div>
        <div><label>Idle</label><strong>{{ $summary['idle'] }}</strong></div>
        <div><label>Oldest idle</label><strong>{{ $summary['oldest_idle'] }} s</strong></div>
        @foreach ($summary['by_login'] as $login => $n)
            <div><label>{{ $login }}</label><strong>{{ $n }}</strong></div>
        @endforeach
        <div><label>This page's session</label><strong>{{ $rows[0]['me'] ?? 'n/a' }}</strong></div>
    </div>

    <div class="bar" style="margin:6px 0">
        <button class="primary" wire:click="runExperiment" wire:loading.attr="disabled" title="Opens 5 connections, releases them, opens 5 again, then 5 with pooling off">Run pool experiment</button>
        <button wire:click="$refresh">Refresh</button>
        <label style="display:flex;align-items:center;gap:6px;margin:0;font-weight:400"><input type="checkbox" wire:model.live="poll"> Auto-refresh every 3 s</label>
        <span wire:loading wire:target="runExperiment" class="muted">running...</span>
    </div>

    @if ($experiment)
        @if (isset($experiment['error']))
            <div class="flash error">{{ $experiment['error'] }}</div>
        @else
            <h3 style="font-size:14px;margin:12px 0 4px">Pool experiment ({{ $experiment['at'] }})</h3>
            <table>
                <thead><tr><th>Round</th><th>Pooling</th><th>SQL Server sessions used</th><th class="num">Avg connect + first query</th><th>After release</th></tr></thead>
                <tbody>
                    <tr>
                        <td>1. Open {{ $experiment['n'] }}, then release</td><td>on</td>
                        <td>{{ implode(', ', $experiment['a']['spids']) }}</td>
                        <td class="num">{{ $experiment['a']['avg_ms'] }} ms</td>
                        <td>{{ $experiment['a']['alive_after'] ?? '?' }} of {{ $experiment['n'] }} sessions still open on the server</td>
                    </tr>
                    <tr>
                        <td>2. Open {{ $experiment['n'] }} again</td><td>on</td>
                        <td>{{ implode(', ', $experiment['b']['spids']) }}</td>
                        <td class="num">{{ $experiment['b']['avg_ms'] }} ms</td>
                        <td><strong>{{ $experiment['b']['reused'] }} of {{ $experiment['n'] }} sessions reused</strong> from round 1</td>
                    </tr>
                    <tr>
                        <td>3. Open {{ $experiment['n'] }}, pooling off</td><td>off</td>
                        <td>{{ implode(', ', $experiment['c']['spids']) }}</td>
                        <td class="num">{{ $experiment['c']['avg_ms'] }} ms</td>
                        <td>{{ $experiment['c']['alive_after'] ?? '?' }} of {{ $experiment['n'] }} still open ({{ $experiment['c']['reused'] }} reused)</td>
                    </tr>
                </tbody>
            </table>
            <p class="muted" style="font-size:12px;margin:4px 0 0">Reused sessions skip the login handshake, so round 2 should be faster than rounds 1 and 3. With pooling off every connection pays a full login and the session closes on release.@unless ($experiment['visible']) Session counts need VIEW SERVER STATE.@endunless</p>
        @endif
    @endif

    <h3 style="font-size:14px;margin:14px 0 4px">Sessions on the server (newest activity first, up to 40)</h3>
    @if ($rows)
        <div style="overflow:auto">
            <table>
                <thead><tr><th class="num">Session</th><th>Login</th><th>Database</th><th>Status</th><th class="num">Idle (s)</th><th>Client</th><th>Program</th><th>Connected</th><th class="num">CPU ms</th><th class="num">Reads</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr @style(['background:var(--hl)' => $r['session_id'] == $r['me']])>
                            <td class="num">{{ $r['session_id'] }}{{ $r['session_id'] == $r['me'] ? ' (this page)' : '' }}</td>
                            <td>{{ $r['login_name'] }}</td>
                            <td>{{ $r['db'] }}</td>
                            <td><span class="pill" @style(['background:var(--ok-pill)' => $r['status'] === 'running'])>{{ $r['status'] === 'sleeping' ? 'idle' : $r['status'] }}</span></td>
                            <td class="num">{{ $r['status'] === 'sleeping' ? $r['idle_s'] : '-' }}</td>
                            <td>{{ $r['client_net_address'] }}</td>
                            <td>{{ \Illuminate\Support\Str::limit((string) $r['program_name'], 28) }}</td>
                            <td style="white-space:nowrap">{{ \Illuminate\Support\Str::of((string) $r['login_time'])->limit(19, '') }}</td>
                            <td class="num">{{ number_format($r['cpu_time']) }}</td>
                            <td class="num">{{ number_format($r['logical_reads']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="muted">No sessions visible.</p>
    @endif

    @if ($driver)
        <p class="muted" style="font-size:12px;margin:10px 0 0">
            Driver: {{ $driver['client'] }} (ODBC {{ $driver['odbc'] }}) · PHP SAPI: {{ $driver['php'] }} · pooling: {{ $driver['pooling'] }} · login timeout {{ $driver['login_timeout'] }} · retry wrapper: {{ $driver['retry'] }}
        </p>
    @endif
</details>
