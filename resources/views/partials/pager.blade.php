<div class="pager">
    <span>{{ $rows->total() }} {{ \Illuminate\Support\Str::plural('record', $rows->total()) }}
        @if ($rows->total() > 0) · showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} @endif</span>
    <button type="button" wire:click="previousPage" @disabled($rows->onFirstPage())>‹ Prev</button>
    <span>Page {{ $rows->currentPage() }} of {{ max($rows->lastPage(), 1) }}</span>
    <button type="button" wire:click="nextPage" @disabled(! $rows->hasMorePages())>Next ›</button>
</div>
