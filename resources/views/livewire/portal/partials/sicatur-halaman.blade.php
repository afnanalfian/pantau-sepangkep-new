{{-- Navigasi halaman + jumlah baris. $p = paginator, $nama = nama halaman (th | rh | lh) --}}
@php
    $akhir = $p->lastPage();
    $kini = $p->currentPage();
    $nomor = collect([1, $akhir, $kini - 1, $kini, $kini + 1])->filter(fn ($n) => $n >= 1 && $n <= $akhir)->unique()->sort()->values();
@endphp
<div class="mt-4 flex flex-col gap-3 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex items-center gap-2 text-[13px] text-navy-500">
        <label for="per-{{ $nama }}">Tampilkan</label>
        <input id="per-{{ $nama }}" type="number" min="5" max="200" list="pilihan-per-hal" wire:model.live.debounce.600ms="perHal"
               class="input h-9 w-20 px-2 py-1 text-center tabular-nums">
        <span>baris · {{ $p->total() ? $p->firstItem().'–'.$p->lastItem().' dari '.$p->total() : '0 nomor' }}</span>
        <datalist id="pilihan-per-hal">@foreach (\App\Livewire\Portal\Sicatur::PILIHAN_PER_HAL as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
    </div>
    @if ($akhir > 1)
        <nav class="flex flex-wrap items-center gap-1" aria-label="Halaman">
            <button wire:click="previousPage('{{ $nama }}')" @disabled($p->onFirstPage()) class="btn btn-sm bg-bps-blue-50 px-2.5 text-bps-blue-700 disabled:opacity-40" aria-label="Sebelumnya"><x-icon name="chevron-left" class="size-4" /></button>
            @foreach ($nomor as $i => $n)
                @if ($i > 0 && $n - $nomor[$i - 1] > 1)<span class="px-1 text-navy-400">…</span>@endif
                <button wire:click="gotoPage({{ $n }}, '{{ $nama }}')" class="btn btn-sm min-w-9 px-2.5 tabular-nums {{ $n === $kini ? 'bg-bps-blue text-white' : 'bg-white text-navy-700 ring-1 ring-line ring-inset hover:bg-navy-50' }}">{{ $n }}</button>
            @endforeach
            <button wire:click="nextPage('{{ $nama }}')" @disabled(! $p->hasMorePages()) class="btn btn-sm bg-bps-blue-50 px-2.5 text-bps-blue-700 disabled:opacity-40" aria-label="Berikutnya"><x-icon name="chevron-right" class="size-4" /></button>
        </nav>
    @endif
</div>
