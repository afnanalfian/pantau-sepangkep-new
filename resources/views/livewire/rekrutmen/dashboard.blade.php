@php
    $d = $this->data;
    $n = max(1, $d['total']);
@endphp
<div>
    <x-rekrutmen-nav :periode="$periode">
        @if ($this->periodes->count() > 1)
            <select wire:model.live="periode" class="input w-auto py-2" aria-label="Periode">
                @foreach ($this->periodes as $pr)<option value="{{ $pr }}">{{ $pr }}</option>@endforeach
            </select>
        @elseif ($periode)
            <span class="chip bg-navy-50 text-navy-600 ring-line">Periode {{ $periode }}</span>
        @endif
        @if (auth()->user()->is_admin)
            <button wire:click="bukaImpor" class="btn btn-blue"><x-icon name="upload" class="size-4" /> Impor Excel</button>
        @endif
    </x-rekrutmen-nav>

    @if (! $d['total'])
        <x-empty icon="users" title="Belum ada data petugas" :text="auth()->user()->is_admin ? 'Klik “Impor Excel” untuk memasukkan hasil rekrutmen.' : 'Admin belum mengimpor data hasil rekrutmen.'" />
    @else
        {{-- Ringkasan --}}
        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
            @foreach ([
                ['Total petugas', $d['total'], 'users', 'bg-navy-50 text-navy-700', route('rekrutmen.index', ['periode' => $periode])],
                ['Direkomendasikan', $d['rekomendasi'], 'star', 'bg-bps-green-50 text-bps-green-700', route('rekrutmen.index', ['periode' => $periode, 'rekomendasi' => 'ya'])],
                ['Sudah ditawarkan', $d['penawaran']['sudah'], 'send', 'bg-bps-blue-50 text-bps-blue-700', route('rekrutmen.index', ['periode' => $periode, 'penawaran' => 'sudah'])],
                ['Belum ditawarkan', $d['penawaran']['belum'], 'clock', 'bg-amber-50 text-amber-700', route('rekrutmen.index', ['periode' => $periode, 'penawaran' => 'belum'])],
                ['Tidak eligible', $d['penawaran']['tidak_eligible'], 'x', 'bg-rose-50 text-rose-700', route('rekrutmen.index', ['periode' => $periode, 'penawaran' => 'tidak_eligible'])],
            ] as [$l, $v, $ic, $c, $href])
                <a href="{{ $href }}" wire:navigate class="card flex items-center gap-3 p-4 transition hover:border-navy-300 {{ $loop->first ? 'col-span-2 lg:col-span-1' : '' }}">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $c }}"><x-icon :name="$ic" class="size-5" /></span>
                    <span class="min-w-0">
                        <span class="block text-2xl font-extrabold tabular-nums">{{ number_format($v, 0, ',', '.') }}</span>
                        <span class="block truncate text-xs text-navy-500">{{ $l }}</span>
                        @unless ($loop->first)<span class="block text-[11px] font-semibold text-navy-400">{{ round($v / $n * 100) }}%</span>@endunless
                    </span>
                </a>
            @endforeach
        </div>

        {{-- Progres penawaran --}}
        <section class="card mb-5 p-5">
            <div class="mb-2 flex items-center justify-between text-sm">
                <h2 class="font-bold">Progres penawaran</h2>
                <span class="text-navy-500">{{ $d['penawaran']['sudah'] + $d['penawaran']['tidak_eligible'] }} dari {{ $d['total'] }} sudah ditindaklanjuti</span>
            </div>
            <div class="flex h-4 overflow-hidden rounded-full bg-navy-50">
                <span class="bg-bps-blue" style="width: {{ $d['penawaran']['sudah'] / $n * 100 }}%" title="Sudah ditawarkan"></span>
                <span class="bg-rose-400" style="width: {{ $d['penawaran']['tidak_eligible'] / $n * 100 }}%" title="Tidak eligible"></span>
            </div>
            <div class="mt-2 flex flex-wrap gap-x-4 text-xs text-navy-500">
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-bps-blue"></span>Sudah ditawarkan</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-rose-400"></span>Tidak eligible</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-navy-100"></span>Belum ditawarkan</span>
            </div>
        </section>

        {{-- Per kecamatan --}}
        <section class="card mb-5 overflow-hidden">
            <h2 class="px-5 pt-5 font-bold">Per kecamatan</h2>
            <p class="px-5 text-xs text-navy-500">Klik nama kecamatan untuk melihat petugasnya.</p>
            @php $maxKec = max(1, $d['kecamatan']->max('total')); @endphp
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-navy-500">
                        <tr class="border-y border-line bg-paper/60">
                            <th class="px-5 py-2.5">Kecamatan</th>
                            <th class="px-3 py-2.5 text-right">Petugas</th>
                            <th class="hidden w-[30%] px-3 py-2.5 md:table-cell"></th>
                            <th class="px-3 py-2.5 text-right">Pernah BPS</th>
                            <th class="px-3 py-2.5 text-right">Direkomendasikan</th>
                            <th class="px-3 py-2.5 text-right">Ditawarkan</th>
                            <th class="px-5 py-2.5 text-right">Tidak eligible</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($d['kecamatan'] as $k)
                            <tr class="hover:bg-navy-50/40">
                                <td class="px-5 py-2.5 font-medium"><a href="{{ route('rekrutmen.index', ['periode' => $periode, 'kecamatan' => $k['nama']]) }}" wire:navigate class="hover:text-bps-blue-700 hover:underline">{{ $k['kode'] ? '('.$k['kode'].') ' : '' }}{{ \Illuminate\Support\Str::title(mb_strtolower($k['nama'])) }}</a></td>
                                <td class="px-3 py-2.5 text-right font-bold tabular-nums">{{ $k['total'] }}</td>
                                <td class="hidden px-3 py-2.5 md:table-cell">
                                    <div class="flex h-3 overflow-hidden rounded-full bg-navy-50" style="width: {{ $k['total'] / $maxKec * 100 }}%">
                                        <span class="bg-bps-blue" style="width: {{ $k['sudah'] / $k['total'] * 100 }}%"></span>
                                        <span class="bg-rose-400" style="width: {{ $k['tidak'] / $k['total'] * 100 }}%"></span>
                                        <span class="flex-1 bg-navy-200"></span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums text-navy-600">{{ $k['pengalaman'] }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums {{ $k['rekomendasi'] ? 'font-semibold text-bps-green-700' : 'text-navy-400' }}">{{ $k['rekomendasi'] }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums {{ $k['sudah'] ? 'font-semibold text-bps-blue-700' : 'text-navy-400' }}">{{ $k['sudah'] }}</td>
                                <td class="px-5 py-2.5 text-right tabular-nums {{ $k['tidak'] ? 'font-semibold text-rose-700' : 'text-navy-400' }}">{{ $k['tidak'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Komposisi --}}
        <div class="mb-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ([['Posisi', $d['posisi'], 'bg-bps-blue'], ['Pendidikan', $d['pendidikan'], 'bg-violet-500'], ['Kelompok umur', $d['umur'], 'bg-bps-orange'], ['Jenis kelamin', collect($d['jk']), 'bg-rose-400'], ['Pengalaman', $d['pengalaman'], 'bg-bps-green']] as [$judul, $rows, $warna])
                <section class="card p-5">
                    <h2 class="mb-3 font-bold">{{ $judul }}</h2>
                    <ul class="space-y-2.5">
                        @foreach ($rows as $label => $v)
                            <li class="text-sm">
                                <div class="mb-1 flex justify-between gap-2"><span class="truncate text-navy-700">{{ $label }}</span><span class="shrink-0 font-semibold tabular-nums">{{ $v }} <span class="font-normal text-navy-400">({{ round($v / $n * 100) }}%)</span></span></div>
                                <div class="h-2 overflow-hidden rounded-full bg-navy-50"><span class="block h-full rounded-full {{ $warna }}" style="width: {{ $v / $n * 100 }}%"></span></div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <section class="card p-5">
                <h2 class="mb-3 font-bold">Kesiapan &amp; perangkat</h2>
                <ul class="space-y-2.5">
                    @foreach ($d['kesiapan'] as $label => $v)
                        <li class="text-sm">
                            <div class="mb-1 flex justify-between gap-2"><span class="text-navy-700">{{ $label }}</span><span class="font-semibold tabular-nums">{{ $v['pct'] }}% <span class="font-normal text-navy-400">({{ $v['n'] }})</span></span></div>
                            <div class="h-2 overflow-hidden rounded-full bg-navy-50"><span class="block h-full rounded-full bg-teal-500" style="width: {{ $v['pct'] }}%"></span></div>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-xs text-navy-500">{{ $d['kldi'] }} petugas terikat kontrak KLDI lain.</p>
            </section>
        </div>

        @if ($d['terakhir']->isNotEmpty())
            <section class="card mb-5">
                <h2 class="px-5 pt-5 font-bold">Rekomendasi terbaru</h2>
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($d['terakhir'] as $p)
                        <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                            <x-icon name="star" class="size-4 shrink-0 text-bps-green" />
                            <a href="{{ route('rekrutmen.show', $p) }}" wire:navigate class="min-w-0 flex-1 truncate font-medium hover:underline">{{ $p->nama }} <span class="font-normal text-navy-500">· {{ \Illuminate\Support\Str::title(mb_strtolower($p->desa ?? '')) }}</span></a>
                            <span class="shrink-0 text-xs text-navy-500">{{ $p->direkomendasikanOleh?->display_name }} · {{ $p->direkomendasikan_pada->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if (auth()->user()->is_admin)
            <p class="text-right text-xs"><button wire:click="$set('hapusTampil', true)" class="text-navy-400 underline hover:text-rose-600">Hapus data periode {{ $periode }}</button></p>
        @endif
    @endif

    {{-- Modal impor --}}
    @if ($imporTampil)
        <x-modal :show="true" close="$set('imporTampil', false)" title="Impor hasil rekrutmen" width="max-w-[560px]">
            <p class="mb-4 text-sm text-navy-600">Unggah file Excel ekspor hasil rekrutmen (kolom Nama Lengkap, Posisi, Alamat Kecamatan, Alamat Desa/Kel, SOBAT ID, dst.). Bila petugas sudah ada (Sobat ID / email sama), datanya diperbarui dan <b>status rekomendasi &amp; penawaran tetap</b>.</p>
            <label class="label" for="rk-file">File Excel</label>
            <input id="rk-file" type="file" wire:model="file" accept=".xlsx,.xls" class="input py-2 @error('file') input-error @enderror">
            <div wire:loading wire:target="file" class="hint">Mengunggah…</div>
            @error('file') <p class="error">{{ $message }}</p> @enderror
            <label class="label mt-4" for="rk-periode">Nama periode</label>
            <input id="rk-periode" wire:model="imporPeriode" type="text" list="rk-periodes" class="input @error('imporPeriode') input-error @enderror" placeholder="mis. Kepka 2026">
            <datalist id="rk-periodes">@foreach ($this->periodes as $pr)<option value="{{ $pr }}"></option>@endforeach</datalist>
            @error('imporPeriode') <p class="error">{{ $message }}</p> @enderror
            <p class="hint">Pilih periode yang sudah ada untuk memperbarui datanya, atau tulis nama baru.</p>
            @if ($imporHasil)
                <div class="mt-4 rounded-xl {{ $imporHasil['disimpan'] ? 'bg-bps-green-50 text-bps-green-800' : 'bg-bps-blue-50 text-navy-800' }} p-3 text-sm">
                    <p class="font-semibold">{{ $imporHasil['disimpan'] ? 'Impor selesai' : 'Hasil pemeriksaan (belum disimpan)' }}</p>
                    <p>{{ $imporHasil['total'] }} baris petugas · {{ $imporHasil['baru'] }} baru · {{ $imporHasil['diperbarui'] }} diperbarui</p>
                    @foreach (array_slice($imporHasil['masalah'], 0, 5) as $m)<p class="text-xs text-rose-700">{{ $m }}</p>@endforeach
                </div>
            @endif
            <x-slot:footer>
                <button wire:click="$set('imporTampil', false)" class="btn btn-ghost">{{ ($imporHasil['disimpan'] ?? false) ? 'Tutup' : 'Batal' }}</button>
                <button wire:click="impor(false)" class="btn btn-ghost" wire:loading.attr="disabled" wire:target="impor,file">Periksa dulu</button>
                <button wire:click="impor(true)" class="btn btn-blue" wire:loading.attr="disabled" wire:target="impor,file">Impor</button>
            </x-slot:footer>
        </x-modal>
    @endif

    @if ($hapusTampil)
        <x-modal :show="true" close="$set('hapusTampil', false)" title="Hapus data periode?" width="max-w-[480px]">
            <p class="text-sm">Semua petugas periode <b>{{ $periode }}</b> ({{ $d['total'] }} orang) beserta status rekomendasi &amp; penawarannya akan dihapus permanen.</p>
            <x-slot:footer>
                <button wire:click="$set('hapusTampil', false)" class="btn btn-ghost">Batal</button>
                <button wire:click="hapusPeriode" class="btn btn-danger">Hapus</button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
