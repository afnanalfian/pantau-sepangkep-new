@props(['periode' => null])
{{-- Judul & sub-menu Perekrutan Petugas; isi slot = tombol aksi di kanan --}}
<div class="mb-5 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="max-w-2xl">
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Perekrutan Petugas</h1>
        <p class="mt-1 text-navy-500">Hasil rekrutmen calon petugas lapangan: rekomendasi dan status penawaran per petugas.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
</div>
<nav class="mb-5 flex gap-1 border-b border-line" aria-label="Menu perekrutan">
    @foreach ([['Dashboard', 'rekrutmen.dashboard', 'rekrutmen.dashboard', 'chart'], ['Data petugas', 'rekrutmen.index', 'rekrutmen.index|rekrutmen.show', 'users']] as [$l, $r, $pola, $ic])
        <a href="{{ route($r, array_filter(['periode' => $periode])) }}" wire:navigate
           class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold {{ request()->routeIs(...explode('|', $pola)) ? 'border-bps-blue text-navy-900' : 'border-transparent text-navy-500 hover:text-navy-800' }}">
            <x-icon :name="$ic" class="size-4" /> {{ $l }}
        </a>
    @endforeach
</nav>
