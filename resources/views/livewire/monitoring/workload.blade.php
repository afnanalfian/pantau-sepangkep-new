<div>
    <x-page-header title="Beban kerja pegawai" subtitle="Tugas tiap pegawai per bulan. Tugas bulan lalu yang belum selesai ikut terbawa ke bulan berikutnya.">
        <x-slot:actions>
            <div class="flex items-center gap-1">
                <button wire:click="shift(-1)" class="btn btn-ghost px-2.5" aria-label="Bulan sebelumnya"><x-icon name="chevron-left" class="size-4" /></button>
                <span class="min-w-36 text-center text-sm font-bold">{{ $monthLabel }}</span>
                <button wire:click="shift(1)" class="btn btn-ghost px-2.5" aria-label="Bulan berikutnya"><x-icon name="chevron-right" class="size-4" /></button>
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-5 grid grid-cols-3 gap-3">
        @foreach ($kat as $k => $c)
            <div class="card flex items-center gap-3 p-4">
                <span class="h-10 w-2.5 shrink-0 rounded-full {{ $c['bar'] }}"></span>
                <span class="min-w-0"><span class="block text-2xl font-extrabold tabular-nums">{{ $sum[$k] }}</span><span class="block truncate text-xs text-navy-500">{{ $c['label'] }}</span></span>
            </div>
        @endforeach
    </div>

    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center">
        <div class="relative flex-1">
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-navy-400" />
            <input wire:model.live.debounce.300ms="search" type="search" placeholder="Cari pegawai (nama, jabatan, NIP)…" class="input py-2 pl-9" aria-label="Cari pegawai">
        </div>
        <select wire:model.live="team" class="input w-full py-2 sm:w-56" aria-label="Tim">
            <option value="">Semua tim</option>
            @foreach ($this->teams as $t)<option value="{{ $t->id }}">{{ $t->parent_id ? '— ' : '' }}{{ $t->name }}</option>@endforeach
        </select>
        <select wire:model.live="sort" class="input w-full py-2 sm:w-52" aria-label="Urutkan">
            <option value="total">Tugas terbanyak</option>
            <option value="terlambat">Lewat deadline terbanyak</option>
            <option value="selesai">Selesai terbanyak</option>
            <option value="nama">Nama</option>
        </select>
    </div>

    <section class="card p-4 sm:p-5" wire:loading.class="opacity-60">
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="font-bold">Jumlah tugas per pegawai</h2>
                <p class="text-xs text-navy-500">{{ $monthLabel }} · {{ $isCurrent ? 'per hari ini' : 'per akhir bulan' }} · klik batang untuk melihat rincian tugas</p>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-navy-600">
                @foreach ($kat as $c)<span class="flex items-center gap-1.5"><span class="size-3 rounded-sm {{ $c['bar'] }}"></span>{{ $c['label'] }}</span>@endforeach
            </div>
        </div>

        @if ($this->rows->isEmpty())
            <x-empty icon="users" title="Pegawai tidak ditemukan" text="Coba kata kunci atau tim lain." />
        @else
            <div class="flex">
                {{-- Sumbu Y: nama pegawai --}}
                <div class="w-28 shrink-0 sm:w-52">
                    @foreach ($this->rows as $r)
                        <button type="button" wire:key="yn-{{ $r['user']->id }}" wire:click="$set('pegawai', {{ $pegawai === $r['user']->id ? 'null' : $r['user']->id }})"
                                class="flex h-9 w-full items-center justify-end pr-3 text-right text-[11px] leading-tight sm:text-xs {{ $pegawai === $r['user']->id ? 'font-bold text-bps-blue-700' : 'text-navy-700 hover:text-navy-900' }}"
                                title="{{ $r['user']->display_name }}">
                            <span class="line-clamp-2">{{ $r['user']->name ? \Illuminate\Support\Str::of($r['user']->name)->before(',') : $r['user']->username }}</span>
                        </button>
                    @endforeach
                </div>

                {{-- Area grafik --}}
                <div class="relative min-w-0 flex-1 border-l-2 border-navy-300">
                    @foreach ($ticks as $tk)
                        @if ($tk > 0)<div class="pointer-events-none absolute inset-y-0 border-l border-dashed border-navy-100" style="left: {{ $tk / $skala * 100 }}%"></div>@endif
                    @endforeach
                    @foreach ($this->rows as $r)
                        @php $aktif = $pegawai === $r['user']->id; @endphp
                        <button type="button" wire:key="bar-{{ $r['user']->id }}" wire:click="$set('pegawai', {{ $aktif ? 'null' : $r['user']->id }})"
                                class="group relative flex h-9 w-full items-center {{ $aktif ? 'bg-bps-blue-50/70' : 'hover:bg-navy-50/70' }}"
                                title="{{ $r['user']->display_name }}: {{ $r['selesai'] }} selesai, {{ $r['berjalan'] }} berjalan, {{ $r['terlambat'] }} lewat deadline">
                            @if ($r['total'])
                                <span class="flex h-6 overflow-hidden rounded-r-md shadow-sm transition-[width] duration-500" style="width: {{ $r['total'] / $skala * 100 }}%">
                                    @foreach (['selesai', 'berjalan', 'terlambat'] as $k)
                                        @if ($r[$k])
                                            <span class="flex h-full items-center justify-center text-[11px] font-bold text-white {{ $kat[$k]['bar'] }}" style="width: {{ $r[$k] / $r['total'] * 100 }}%">
                                                <span class="{{ $r[$k] / $skala >= 0.04 ? '' : 'sr-only' }}">{{ $r[$k] }}</span>
                                            </span>
                                        @endif
                                    @endforeach
                                </span>
                                <span class="ml-2 text-xs font-extrabold tabular-nums text-navy-900">{{ $r['total'] }}</span>
                            @else
                                <span class="ml-2 text-[11px] text-navy-400">0</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Sumbu X --}}
            <div class="flex">
                <div class="w-28 shrink-0 sm:w-52"></div>
                <div class="relative h-6 flex-1 border-t-2 border-navy-300">
                    @foreach ($ticks as $tk)
                        <span class="absolute top-1 -translate-x-1/2 text-[11px] tabular-nums text-navy-500" style="left: {{ $tk / $skala * 100 }}%">{{ $tk }}</span>
                    @endforeach
                </div>
            </div>
            <p class="mt-1 text-center text-xs text-navy-500">Jumlah tugas</p>
        @endif
    </section>

    {{-- Rincian tugas pegawai yang dipilih --}}
    @if ($detail)
        @php $u = $detail['user']; @endphp
        <section class="card mt-5 scroll-mt-24" wire:key="detail-{{ $u->id }}-{{ $month }}" x-data x-init="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
            <header class="flex items-center gap-3 border-b border-line px-5 py-4">
                <x-avatar :user="$u" size="sm" />
                <div class="min-w-0 flex-1">
                    <h2 class="truncate font-bold">{{ $u->display_name }}</h2>
                    <p class="truncate text-xs text-navy-500">{{ $u->jabatan ?: '@'.$u->username }} · {{ $detail['total'] }} tugas di {{ $monthLabel }}</p>
                </div>
                <button wire:click="$set('pegawai', null)" class="btn btn-quiet p-1.5" aria-label="Tutup"><x-icon name="x" class="size-5" /></button>
            </header>
            <ul class="divide-y divide-line">
                @forelse ($detail['items'] as $i)
                    @php $t = $i['task']; @endphp
                    <li class="flex items-start gap-3 px-5 py-2.5 text-sm">
                        <span class="mt-1.5 size-2.5 shrink-0 rounded-sm {{ $kat[$i['kat']]['bar'] }}"></span>
                        <span class="min-w-0 flex-1">
                            @if (isset($bisaBuka[$t->id]))
                                <a href="{{ route('tasks.show', $t) }}" wire:navigate class="font-medium hover:text-bps-blue-700 hover:underline">{{ $t->title }}</a>
                            @else
                                <span class="font-medium">{{ $t->title }}</span>
                            @endif
                            <span class="block text-xs text-navy-500">
                                {{ $kat[$i['kat']]['label'] }}{{ $i['alih'] ? ' (diambil alih ketua tim)' : '' }}
                                · deadline {{ $i['due'] ? tgl($i['due']) : '–' }}@if ($i['done']) · selesai {{ tgl($t->completed_at) }}@endif
                            </span>
                        </span>
                    </li>
                @empty
                    <li class="px-5 py-6 text-sm text-navy-500">Tidak ada tugas di bulan ini.</li>
                @endforelse
            </ul>
        </section>
    @endif
</div>
