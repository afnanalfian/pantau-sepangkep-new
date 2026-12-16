<div>
    <x-rekrutmen-nav :periode="$periode">
        @if ($this->periodes->count() > 1)
            <select wire:model.live="periode" class="input w-auto py-2" aria-label="Periode">
                @foreach ($this->periodes as $pr)<option value="{{ $pr }}">{{ $pr }}</option>@endforeach
            </select>
        @endif
        @if ($periode)
            <a href="{{ route('rekrutmen.ekspor', array_filter(['periode' => $periode, 'q' => $cari, 'kecamatan' => $kecamatan, 'desa' => $desa, 'posisi' => $posisi, 'jk' => $jk, 'pendidikan' => $pendidikan, 'rekomendasi' => $rekomendasi, 'penawaran' => $penawaran, 'pengalaman' => $pengalaman, 'kldi' => $kldi, 'siap' => $siap, 'umurMin' => $umurMin, 'umurMax' => $umurMax])) }}" class="btn btn-ghost"><x-icon name="download" class="size-4" /> Unduh Excel</a>
        @endif
    </x-rekrutmen-nav>

    @if (! $periode)
        <x-empty icon="users" title="Belum ada data petugas" text="Admin dapat mengimpor file Excel hasil rekrutmen dari halaman Dashboard." />
    @else
        @php $r = $this->ringkas; $nf = $this->jumlahFilter(); @endphp
        {{-- Pencarian & filter --}}
        <section class="card mb-4 p-4">
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[minmax(14rem,1.6fr)_repeat(5,minmax(0,1fr))]">
                <div class="relative sm:col-span-2 lg:col-span-1">
                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-navy-300" />
                    <input wire:model.live.debounce.300ms="cari" type="search" placeholder="Cari nama, Sobat ID, no HP, email, alamat" class="input py-2 pl-9" aria-label="Cari petugas">
                </div>
                <select wire:model.live="kecamatan" class="input py-2" aria-label="Kecamatan">
                    <option value="">Semua kecamatan</option>
                    @foreach ($this->opsi['kecamatan'] as $k)<option value="{{ $k->kecamatan }}">{{ $k->kecamatan }}</option>@endforeach
                </select>
                <select wire:model.live="desa" class="input py-2" aria-label="Desa/kelurahan" @disabled(! $kecamatan)>
                    <option value="">{{ $kecamatan ? 'Semua desa/kel.' : 'Pilih kecamatan dulu' }}</option>
                    @foreach ($this->opsi['desa'] as $d)<option value="{{ $d->desa }}">{{ $d->desa }}</option>@endforeach
                </select>
                <select wire:model.live="posisi" class="input py-2" aria-label="Posisi">
                    <option value="">Semua posisi</option>
                    @foreach ($this->opsi['posisi'] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                </select>
                <select wire:model.live="rekomendasi" class="input py-2" aria-label="Rekomendasi">
                    <option value="">Rekomendasi: semua</option><option value="ya">Direkomendasikan</option><option value="belum">Belum direkomendasikan</option>
                </select>
                <select wire:model.live="penawaran" class="input py-2" aria-label="Penawaran">
                    <option value="">Penawaran: semua</option>
                    @foreach (\App\Models\Rekrutmen\Petugas::PENAWARAN as $k => $v)<option value="{{ $k }}">{{ $v['label'] }}</option>@endforeach
                </select>
            </div>

            <div x-data="{ buka: @js($filterLengkap) }">
                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <button type="button" @click="buka = !buka" class="inline-flex items-center gap-1.5 font-semibold text-bps-blue-700 hover:underline">
                        <x-icon name="filter" class="size-4" /> Filter lainnya <x-icon name="chevron-down" class="size-4 transition" ::class="buka && 'rotate-180'" />
                    </button>
                    @if ($nf || $cari)
                        <button wire:click="resetFilter" class="text-navy-500 underline hover:text-navy-800">Hapus semua filter ({{ $nf + ($cari ? 1 : 0) }})</button>
                    @endif
                    <span class="ml-auto flex items-center gap-2 text-xs text-navy-500">
                        Urutkan
                        <select wire:model.live="urut" class="input w-auto py-1.5 text-xs" aria-label="Urutkan">
                            <option value="nama">Nama A–Z</option><option value="kecamatan">Wilayah</option><option value="umur">Umur termuda</option>
                            <option value="pengalaman">Berpengalaman dulu</option><option value="terbaru">Status terakhir diubah</option>
                        </select>
                    </span>
                </div>
                <div x-show="buka" x-collapse x-cloak class="mt-3 grid gap-3 border-t border-line pt-3 sm:grid-cols-2 lg:grid-cols-5">
                    <select wire:model.live="jk" class="input py-2" aria-label="Jenis kelamin">
                        <option value="">Semua jenis kelamin</option><option value="L">Laki-laki</option><option value="P">Perempuan</option>
                    </select>
                    <select wire:model.live="pendidikan" class="input py-2" aria-label="Pendidikan">
                        <option value="">Semua pendidikan</option>
                        @foreach ($this->opsi['pendidikan'] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                    </select>
                    <select wire:model.live="pengalaman" class="input py-2" aria-label="Pengalaman">
                        <option value="">Semua pengalaman</option>
                        <option value="pernah">Pernah pendataan BPS</option><option value="belum">Belum pernah pendataan BPS</option>
                        <option value="capi">Berpengalaman CAPI</option>
                        @foreach (\App\Models\Rekrutmen\Petugas::PENGALAMAN as $s)<option value="{{ $s }}">Pernah {{ $s }}</option>@endforeach
                    </select>
                    <select wire:model.live="kldi" class="input py-2" aria-label="Kontrak KLDI">
                        <option value="">Kontrak KLDI: semua</option><option value="bebas">Tidak terikat KLDI lain</option><option value="terikat">Terikat KLDI lain</option>
                    </select>
                    <div class="flex items-center gap-2">
                        <input wire:model.live.debounce.500ms="umurMin" type="number" min="15" max="80" placeholder="Umur min" class="input py-2" aria-label="Umur minimal">
                        <span class="text-navy-400">–</span>
                        <input wire:model.live.debounce.500ms="umurMax" type="number" min="15" max="80" placeholder="maks" class="input py-2" aria-label="Umur maksimal">
                    </div>
                    <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-5">
                        <span class="text-xs font-semibold text-navy-500">Wajib punya/bisa:</span>
                        @foreach (\App\Livewire\Rekrutmen\Index::SIAP as $k => $l)
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset transition {{ in_array($k, $siap, true) ? 'bg-bps-blue-50 text-bps-blue-700 ring-bps-blue/40' : 'text-navy-600 ring-line hover:bg-navy-50' }}">
                                <input type="checkbox" value="{{ $k }}" wire:model.live="siap" class="sr-only"> {{ $l }}
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            <span><b class="tabular-nums">{{ number_format($r['total'], 0, ',', '.') }}</b> petugas</span>
            <span class="text-bps-green-700"><b class="tabular-nums">{{ $r['rekomendasi'] }}</b> direkomendasikan</span>
            <span class="text-bps-blue-700"><b class="tabular-nums">{{ $r['sudah'] }}</b> sudah ditawarkan</span>
            <span class="text-rose-700"><b class="tabular-nums">{{ $r['tidak_eligible'] }}</b> tidak eligible</span>
        </div>

        <section class="card overflow-hidden" wire:loading.class="opacity-60" wire:target="cari,kecamatan,desa,posisi,rekomendasi,penawaran,jk,pendidikan,pengalaman,kldi,siap,umurMin,umurMax,urut,resetFilter,gotoPage,nextPage,previousPage">
            <ul class="divide-y divide-line">
                @forelse ($petugas as $p)
                    <li wire:key="pt-{{ $p->id }}" class="grid gap-3 px-4 py-4 sm:px-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1.2fr)_13rem] lg:items-center">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full text-sm font-bold {{ $p->jk === 'P' ? 'bg-rose-50 text-rose-700' : 'bg-bps-blue-50 text-bps-blue-700' }}">{{ mb_strtoupper(mb_substr($p->nama, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <a href="{{ route('rekrutmen.show', $p) }}" wire:navigate class="block truncate font-semibold hover:text-bps-blue-700 hover:underline">{{ $p->nama }}</a>
                                <p class="truncate text-xs text-navy-500">{{ $p->posisi ?: '–' }}</p>
                                <p class="truncate text-xs text-navy-500">{{ $p->jkLabel() }} · {{ $p->umur ? $p->umur.' th' : '–' }} · {{ $p->pendidikan ?: '–' }}</p>
                            </div>
                        </div>
                        <div class="min-w-0 text-sm">
                            <p class="truncate font-medium">{{ $p->desa ? \Illuminate\Support\Str::title(mb_strtolower($p->desa)) : '–' }}</p>
                            <p class="truncate text-xs text-navy-500">Kec. {{ $p->kecamatan ? \Illuminate\Support\Str::title(mb_strtolower($p->kecamatan)) : '–' }}</p>
                            <p class="truncate text-xs text-navy-500">{{ $p->pekerjaan ?: '' }}{{ $p->terikat_kldi ? ' · terikat KLDI' : '' }}</p>
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap gap-1">
                                @if ($p->pernah_bps)
                                    @forelse ($p->pengalaman ?? [] as $s)<span class="chip bg-violet-50 text-violet-700 ring-violet-600/20">{{ $s }}</span>@empty<span class="chip bg-violet-50 text-violet-700 ring-violet-600/20">Pernah pendataan BPS</span>@endforelse
                                @else
                                    <span class="chip bg-navy-50 text-navy-500 ring-line">Belum pernah pendataan</span>
                                @endif
                                @if ($p->capi)<span class="chip bg-bps-orange/10 text-bps-orange-700 ring-bps-orange/30">CAPI</span>@endif
                            </div>
                            <p class="mt-1.5 text-xs text-navy-500">
                                {{ collect(['Motor' => $p->punya_motor, 'Android' => $p->android, 'Laptop' => $p->punya_laptop, 'Komputer' => $p->bisa_komputer])->map(fn ($v, $k) => ($v ? '✓ ' : '✗ ').$k)->join(' · ') }}
                            </p>
                        </div>
                        @include('livewire.rekrutmen.partials.status', ['p' => $p, 'kompak' => true])
                    </li>
                @empty
                    <li><x-empty icon="search" title="Tidak ada petugas yang cocok" text="Coba ubah kata kunci atau filter." /></li>
                @endforelse
            </ul>
            @if ($petugas->hasPages() || $petugas->total() > 25)
                <div class="flex flex-col gap-3 border-t border-line px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <span class="flex items-center gap-2 text-xs text-navy-500">
                        <select wire:model.live="perHal" class="input w-auto py-1 text-xs" aria-label="Baris per halaman"><option>25</option><option>50</option><option>100</option></select>
                        per halaman · {{ $petugas->firstItem() }}–{{ $petugas->lastItem() }} dari {{ $petugas->total() }}
                    </span>
                    {{ $petugas->onEachSide(1)->links() }}
                </div>
            @endif
        </section>
    @endif
</div>
