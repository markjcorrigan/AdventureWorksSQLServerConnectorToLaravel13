<?php

namespace App\Livewire\Lab;

use Lab\SqlsrvConnector\SlowQueryStore;
use Livewire\Attributes\On;
use Livewire\Component;

/** Slow-statement log viewer for the Query Lab (reads the package's JSON-lines file). */
class SlowLog extends Component
{
    public int $minMs = 0;

    /** Re-render (and so re-read the file) whenever the playground ran a query. */
    #[On('query-ran')]
    public function refreshLog(): void
    {
    }

    public function clear(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        SlowQueryStore::clear();
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        return view('livewire.lab.slow-log', [
            'rows' => SlowQueryStore::recent(50, $this->minMs),
            'enabled' => (bool) config('sqlsrv-connector.slow_log.enabled'),
            'threshold' => (int) config('sqlsrv-connector.slow_log.threshold_ms'),
        ]);
    }
}
