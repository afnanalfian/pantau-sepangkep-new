<div>
    <x-page-header title="Kalender" subtitle="Deadline tugas, apel, dan rapat per tanggal.">
        <x-slot:actions>
            @if (auth()->user()->canMonitor())
                <div class="flex rounded-xl bg-navy-50 p-1">
                    <button wire:click="$set('scope', 'mine')" class="tab {{ $scope === 'mine' ? 'active' : '' }}">Saya</button>
                    <button wire:click="$set('scope', 'all')" class="tab {{ $scope === 'all' ? 'active' : '' }}">Tim / kantor</button>
                </div>
            @endif
            <div class="flex items-center gap-1">
                <button wire:click="shift(-1)" class="btn btn-ghost px-2.5" aria-label="Bulan sebelumnya"><x-icon name="chevron-left" class="size-4" /></button>
                <span class="min-w-36 text-center text-sm font-bold">{{ bulan_tahun($start) }}</span>
                <button wire:click="shift(1)" class="btn btn-ghost px-2.5" aria-label="Bulan berikutnya"><x-icon name="chevron-right" class="size-4" /></button>
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="card overflow-hidden">
        <div class="grid grid-cols-7 border-b border-line bg-navy-50/60 text-center text-xs font-semibold text-navy-500">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $d)<div class="py-2.5">{{ $d }}</div>@endforeach
        </div>
        <div class="grid grid-cols-7">
            @foreach ($days as $day)
                @php $d = $day['date']; $in = $d->month === $start->month; @endphp
                <div class="min-h-20 border-r border-b border-line p-1.5 sm:min-h-28 sm:p-2 {{ $in ? '' : 'bg-paper/70' }} {{ $d->isWeekend() ? 'bg-navy-50/30' : '' }}">
                    <span class="inline-grid size-6 place-items-center rounded-full text-xs font-semibold {{ $d->isToday() ? 'bg-bps-orange text-white' : ($in ? 'text-navy-700' : 'text-navy-300') }}">{{ $d->day }}</span>
                    <div class="mt-1 space-y-1">
                        @foreach ($day['agendas'] as $a)
                            @php $ja = \App\Models\PresensiKegiatan::JENIS[$a->jenis] ?? \App\Models\PresensiKegiatan::JENIS['rapat']; @endphp
                            <button type="button" wire:click="$set('agenda', {{ $a->id }})" title="{{ $a->jenisLabel() }}: {{ $a->nama }}{{ $a->jam ? ' · '.substr($a->jam, 0, 5) : '' }}"
                                    class="flex w-full items-center gap-1 truncate rounded-md px-1.5 py-0.5 text-left text-[11px] font-semibold ring-1 ring-inset {{ $ja['class'] }}">
                                <span class="size-1.5 shrink-0 rounded-full {{ $ja['dot'] }}"></span>
                                <span class="hidden truncate sm:inline">{{ $a->jam ? substr($a->jam, 0, 5).' ' : '' }}{{ $a->jenisLabel() }}</span>
                            </button>
                        @endforeach
                        @foreach ($day['tasks']->take(3) as $t)
                            <a href="{{ route('tasks.show', $t) }}" wire:navigate title="{{ $t->title }} – {{ $t->assignee->display_name }}"
                               class="block truncate rounded-md px-1.5 py-0.5 text-[11px] font-medium
                               {{ $t->status === 'selesai' ? 'bg-bps-green-50 text-bps-green-700 line-through decoration-bps-green/50' : ($t->isOverdue() ? 'bg-rose-50 text-rose-700' : 'bg-bps-blue-50 text-bps-blue-700') }}">
                                <span class="hidden sm:inline">{{ $t->title }}</span><span class="sm:hidden">•</span>
                            </a>
                        @endforeach
                        @if ($day['tasks']->count() > 3)<p class="px-1 text-[10px] text-navy-500">+{{ $day['tasks']->count() - 3 }} lagi</p>@endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-4 py-2.5 text-xs text-navy-500">
            <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-bps-orange"></span>Apel</span>
            <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-bps-blue"></span>Rapat</span>
            <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-bps-blue-50 ring-1 ring-bps-blue/30"></span>Deadline tugas</span>
        </div>
    </div>

    {{-- Daftar apel & rapat bulan ini (mudah dibaca di HP) --}}
    <section class="card mt-5">
        <h2 class="px-5 pt-5 font-bold">Apel &amp; rapat {{ bulan_tahun($start) }}</h2>
        <ul class="mt-2 divide-y divide-line">
            @forelse ($agendaBulan as $a)
                @php $ja = \App\Models\PresensiKegiatan::JENIS[$a->jenis] ?? \App\Models\PresensiKegiatan::JENIS['rapat']; @endphp
                <li wire:key="ag-{{ $a->id }}">
                    <button type="button" wire:click="$set('agenda', {{ $a->id }})" class="flex w-full items-center gap-3 px-5 py-3 text-left hover:bg-navy-50/60 {{ $a->tanggal->lt(today()) ? 'opacity-60' : '' }}">
                        <span class="grid w-12 shrink-0 place-items-center rounded-xl bg-paper py-1.5 text-center leading-tight">
                            <span class="text-lg font-extrabold">{{ $a->tanggal->format('d') }}</span>
                            <span class="text-[10px] font-semibold text-navy-500">{{ tgl($a->tanggal, 'D') }}</span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="chip {{ $ja['class'] }}">{{ $a->jenisLabel() }}</span>
                            <span class="mt-0.5 block truncate font-medium">{{ $a->nama }}</span>
                            <span class="block truncate text-xs text-navy-500">{{ $a->jam ? str_replace(':', '.', substr($a->jam, 0, 5)) : 'Jam belum ditentukan' }}{{ $a->tempat ? ' · '.$a->tempat : '' }}</span>
                        </span>
                        @if ($a->tanggal->isToday())<span class="chip bg-bps-orange text-white ring-bps-orange">Hari ini</span>@endif
                    </button>
                </li>
            @empty
                <li class="px-5 py-6 text-sm text-navy-500">Belum ada apel atau rapat di bulan ini.</li>
            @endforelse
        </ul>
    </section>

    @if ($agenda)
        <x-modal :show="true" close="$set('agenda', null)" :title="$buka ? $buka->jenisLabel() : 'Agenda tidak ditemukan'">
            @if ($buka)
                <div class="space-y-3 text-sm">
                    <p class="text-base font-semibold">{{ $buka->nama }}</p>
                    <dl class="grid grid-cols-[6rem_1fr] gap-x-3 gap-y-2">
                        <dt class="text-navy-500">Tanggal</dt><dd>{{ tgl($buka->tanggal, 'l, j F Y') }}</dd>
                        <dt class="text-navy-500">Jam</dt><dd>{{ $buka->jam ? str_replace(':', '.', substr($buka->jam, 0, 5)).' WITA' : '–' }}</dd>
                        <dt class="text-navy-500">Tempat</dt><dd>{{ $buka->tempat ?: '–' }}</dd>
                        @if ($buka->keterangan)<dt class="text-navy-500">Catatan</dt><dd class="whitespace-pre-line">{{ $buka->keterangan }}</dd>@endif
                    </dl>
                </div>
            @else
                <p class="text-sm text-navy-500">Kegiatan ini sudah dibatalkan atau dihapus.</p>
            @endif
            <x-slot:footer>
                <button wire:click="$set('agenda', null)" class="btn btn-ghost">Tutup</button>
                @if ($buka && auth()->user()->canPresensi())
                    <a href="{{ route('presensi.show', $buka) }}" wire:navigate class="btn btn-blue">Buka daftar hadir</a>
                @endif
            </x-slot:footer>
        </x-modal>
    @endif
</div>
