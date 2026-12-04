<div class="health" wire:poll.30s>
    @if ($health['ok'])
        <span class="dot" style="background:#3ebd93"></span>{{ $health['database'] }} · SQL Server {{ $health['version'] }} · {{ $health['ms'] }} ms
    @else
        <span class="dot" style="background:#e12d39"></span><span title="{{ $health['error'] }}">SQL Server unreachable</span>
    @endif
</div>
