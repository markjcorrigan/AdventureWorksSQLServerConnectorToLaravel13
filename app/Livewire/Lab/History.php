<?php

namespace App\Livewire\Lab;

use App\Models\LabRun;
use Livewire\Attributes\On;
use Livewire\Component;

/** Query history: every Query Lab run and plan request, with change versus the previous run of the same query. */
class History extends Component
{
    public string $show = 'all';   // all | failed | runs | plans
    public string $only = '';      // a query key, or '' for every query

    #[On('query-ran')]
    public function refreshHistory(): void
    {
    }

    public function rerun(string $key): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        $this->dispatch('rerun-query', key: $key);
    }

    public function clear(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        LabRun::query()->delete();
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $q = LabRun::with('user')->latest('id');
        if ($this->only !== '') {
            $q->where('query_key', $this->only);
        }
        match ($this->show) {
            'failed' => $q->where('ok', false),
            'runs' => $q->where('kind', 'run'),
            'plans' => $q->where('kind', '!=', 'run'),
            default => null,
        };
        $rows = $q->limit(40)->get();

        // Change vs the previous timed run of the same query (older rows are lower ids).
        $deltas = [];
        foreach ($rows as $r) {
            if ($r->kind === 'run' && $r->ok && $r->median_ms !== null) {
                $prev = LabRun::where('query_key', $r->query_key)->where('kind', 'run')->where('ok', true)->where('id', '<', $r->id)->whereNotNull('median_ms')->latest('id')->first();
                if ($prev && $prev->median_ms > 0) {
                    $deltas[$r->id] = round(($r->median_ms - $prev->median_ms) / $prev->median_ms * 100);
                }
            }
        }
        $keys = LabRun::select('query_key', 'label')->distinct()->orderBy('label')->get();
        $stats = [
            'total' => LabRun::count(),
            'failed' => LabRun::where('ok', false)->count(),
            'slowest' => LabRun::where('kind', 'run')->where('ok', true)->orderByDesc('median_ms')->first(),
        ];

        return view('livewire.lab.history', compact('rows', 'deltas', 'keys', 'stats'));
    }
}
