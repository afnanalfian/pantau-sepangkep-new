{{-- Kontrol rekomendasi & penawaran. $p = Petugas, $kompak = bool --}}
@php $pw = \App\Models\Rekrutmen\Petugas::PENAWARAN; @endphp
<div class="flex flex-col gap-2 {{ ($kompak ?? false) ? 'sm:items-end' : '' }}">
    @if ($p->direkomendasikan())
        <div class="flex items-center gap-1.5">
            <span class="chip bg-bps-green-50 text-bps-green-700 ring-bps-green/40" title="Direkomendasikan {{ $p->direkomendasikanOleh?->display_name }} · {{ $p->direkomendasikan_pada->translatedFormat('j M Y H.i') }}">
                <x-icon name="check-circle" class="size-3.5" /> Direkomendasikan
            </span>
            @if (auth()->user()->is_admin || $p->direkomendasikan_oleh === auth()->id())
                <button wire:click="batalRekomendasi({{ $p->id }})" wire:confirm="Batalkan rekomendasi untuk {{ $p->nama }}?" class="text-xs text-navy-400 underline hover:text-rose-600">batal</button>
            @endif
        </div>
        <span class="text-[11px] text-navy-500">oleh {{ $p->direkomendasikanOleh?->display_name ?? '–' }} · {{ $p->direkomendasikan_pada->translatedFormat('j M Y') }}</span>
    @else
        <button wire:click="rekomendasikan({{ $p->id }})" wire:loading.attr="disabled" wire:target="rekomendasikan({{ $p->id }})" class="btn btn-sm btn-green px-3">
            <x-icon name="star" class="size-3.5" /> Rekomendasikan
        </button>
    @endif
    <select wire:change="setPenawaran({{ $p->id }}, $event.target.value)" class="input w-auto py-1.5 pr-8 text-xs font-semibold {{ ['belum' => 'text-navy-600', 'sudah' => 'text-bps-blue-700', 'tidak_eligible' => 'text-rose-700'][$p->penawaran] ?? '' }}" aria-label="Status penawaran {{ $p->nama }}"
            title="{{ $p->penawaran_oleh ? 'Diubah '.$p->penawaranOleh?->display_name.' · '.$p->penawaran_pada?->translatedFormat('j M Y H.i') : 'Belum pernah diubah' }}">
        @foreach ($pw as $k => $v)<option value="{{ $k }}" @selected($p->penawaran === $k)>{{ $v['label'] }}</option>@endforeach
    </select>
</div>
