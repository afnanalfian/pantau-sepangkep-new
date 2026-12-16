@php
    $t = fn ($s) => $s ? \Illuminate\Support\Str::title(mb_strtolower($s)) : '–';
    $yt = fn ($b) => $b ? '<span class="font-semibold text-bps-green-700">Ya</span>' : '<span class="text-navy-400">Tidak</span>';
    $pw = \App\Models\Rekrutmen\Petugas::PENAWARAN;
@endphp
<div>
    <x-rekrutmen-nav :periode="$p->periode" />

    <a href="{{ route('rekrutmen.index', ['periode' => $p->periode]) }}" wire:navigate class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-navy-500 hover:text-navy-800"><x-icon name="chevron-left" class="size-4" /> Kembali ke data petugas</a>

    <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-5">
            <section class="card flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                <span class="grid size-16 shrink-0 place-items-center rounded-2xl text-2xl font-extrabold {{ $p->jk === 'P' ? 'bg-rose-50 text-rose-700' : 'bg-bps-blue-50 text-bps-blue-700' }}">{{ mb_strtoupper(mb_substr($p->nama, 0, 1)) }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-xl font-extrabold tracking-tight sm:text-2xl">{{ $p->nama }}</h2>
                    <p class="text-sm text-navy-500">{{ $p->posisi ?: '–' }} · Periode {{ $p->periode }}</p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @if ($p->status_seleksi)<span class="chip bg-bps-green-50 text-bps-green-700 ring-bps-green/40">{{ $p->status_seleksi }}</span>@endif
                        <span class="chip {{ $p->nik_terverifikasi ? 'bg-bps-green-50 text-bps-green-700 ring-bps-green/40' : 'bg-amber-50 text-amber-700 ring-amber-600/25' }}">NIK {{ $p->nik_terverifikasi ? 'terverifikasi' : 'belum terverifikasi' }}</span>
                        @if ($p->jalur_prestasi)<span class="chip bg-violet-50 text-violet-700 ring-violet-600/20">Jalur prestasi</span>@endif
                        @if ($p->terikat_kldi)<span class="chip bg-amber-50 text-amber-700 ring-amber-600/25">Terikat KLDI lain</span>@endif
                    </div>
                </div>
            </section>

            <div class="grid gap-5 md:grid-cols-2">
                @foreach ([
                    ['Identitas', 'user', [
                        ['Jenis kelamin', e($p->jkLabel())],
                        ['Tempat, tgl lahir', e($t($p->tempat_lahir)).', '.($p->tanggal_lahir ? e(tgl($p->tanggal_lahir, 'j F Y')) : '–')],
                        ['Umur', $p->umur ? $p->umur.' tahun' : '–'],
                        ['Status kawin', e($p->status_kawin ?: '–')],
                        ['Pendidikan', e($p->pendidikan ?: '–')],
                    ]],
                    ['Kontak & alamat', 'phone', [
                        ['No HP', $p->waNumber() ? '<a class="font-semibold text-bps-blue-700 hover:underline" href="tel:+'.e($p->waNumber()).'">'.e($p->telpTampil()).'</a> · <a class="text-bps-green-700 hover:underline" target="_blank" rel="noopener" href="https://wa.me/'.e($p->waNumber()).'">WhatsApp</a>' : '–'],
                        ['Email', $p->email ? '<a class="break-all text-bps-blue-700 hover:underline" href="mailto:'.e($p->email).'">'.e($p->email).'</a>' : '–'],
                        ['Sobat ID', e($p->sobat_id ?: '–')],
                        ['Alamat', e($p->alamat ?: '–')],
                        ['Desa/Kel.', e($t($p->desa))],
                        ['Kecamatan', e($t($p->kecamatan))],
                    ]],
                    ['Pekerjaan', 'clipboard', array_values(array_filter([
                        ['Pekerjaan', e($p->pekerjaan ?: '–')],
                        $p->pekerjaan_lain ? ['Keterangan', e($p->pekerjaan_lain)] : null,
                        ['Terikat kontrak KLDI lain', $yt($p->terikat_kldi)],
                        $p->terikat_kldi ? ['Nama KLDI', e($p->nama_kldi ?: '–')] : null,
                        $p->terikat_kldi && $p->ket_kldi ? ['Keterangan KLDI', e($p->ket_kldi)] : null,
                    ]))],
                    ['Pengalaman BPS', 'chart', [
                        ['Pernah pendataan BPS', $yt($p->pernah_bps)],
                        ['Kegiatan yang pernah diikuti', $p->pengalaman ? collect($p->pengalaman)->map(fn ($s) => '<span class="chip bg-violet-50 text-violet-700 ring-violet-600/20">'.e($s).'</span>')->join(' ') : '–'],
                        ['Berpengalaman CAPI', $yt($p->capi)],
                    ]],
                    ['Kesiapan & perangkat', 'phone', [
                        ['Punya kendaraan bermotor', $yt($p->punya_motor)],
                        ['Bisa mengendarai motor', $yt($p->bisa_motor)],
                        ['Punya HP Android', $yt($p->android)],
                        ['HP', e(trim(($p->merk_hp ?? '').' '.($p->tipe_hp ?? '')) ?: '–').($p->ram_hp ? ' · RAM '.e($p->ram_hp).' GB' : '')],
                        ['Bisa komputer', $yt($p->bisa_komputer)],
                        ['Punya laptop', $yt($p->punya_laptop)],
                    ]],
                ] as [$judul, $ic, $rows])
                    <section class="card p-5 {{ $judul === 'Kontak & alamat' ? 'md:row-span-1' : '' }}">
                        <h3 class="mb-3 flex items-center gap-2 font-bold"><x-icon :name="$ic" class="size-4 text-navy-400" /> {{ $judul }}</h3>
                        <dl class="grid grid-cols-[9.5rem_1fr] gap-x-3 gap-y-2 text-sm">
                            @foreach ($rows as [$k, $v])
                                <dt class="text-navy-500">{{ $k }}</dt><dd class="min-w-0">{!! $v !!}</dd>
                            @endforeach
                        </dl>
                    </section>
                @endforeach
            </div>
        </div>

        <aside class="space-y-5 lg:sticky lg:top-20 lg:self-start">
            <section class="card p-5">
                <h3 class="mb-3 font-bold">Status</h3>
                <p class="mb-1.5 text-xs font-semibold tracking-wide text-navy-500 uppercase">Rekomendasi</p>
                <div class="mb-4">@include('livewire.rekrutmen.partials.status', ['p' => $p])</div>
                @if ($p->penawaran_oleh)
                    <p class="text-xs text-navy-500">Penawaran diubah {{ $p->penawaranOleh?->display_name }} · {{ $p->penawaran_pada?->translatedFormat('j M Y H.i') }}</p>
                @endif
            </section>

            <section class="card p-5">
                <h3 class="mb-3 font-bold">Riwayat status</h3>
                <ol class="space-y-2.5 text-sm">
                    @forelse ($p->riwayat as $h)
                        <li class="flex gap-2.5">
                            <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $h->jenis === 'rekomendasi' ? 'bg-bps-green' : 'bg-bps-blue' }}"></span>
                            <span class="min-w-0">
                                <b>{{ $h->user?->display_name ?? '–' }}</b>
                                @if ($h->jenis === 'rekomendasi')
                                    {{ $h->ke === 'direkomendasikan' ? 'merekomendasikan' : 'membatalkan rekomendasi' }}
                                @else
                                    mengubah penawaran: {{ $pw[$h->dari]['label'] ?? $h->dari }} → <b>{{ $pw[$h->ke]['label'] ?? $h->ke }}</b>
                                @endif
                                <span class="block text-xs text-navy-400">{{ $h->created_at?->translatedFormat('j M Y H.i') }}</span>
                            </span>
                        </li>
                    @empty
                        <li class="text-navy-400">Belum ada perubahan.</li>
                    @endforelse
                </ol>
            </section>

            @if ($sedesa->isNotEmpty())
                <section class="card p-5">
                    <h3 class="mb-1 font-bold">Satu desa ({{ $sedesa->count() }})</h3>
                    <p class="mb-3 text-xs text-navy-500">{{ $t($p->desa) }}, Kec. {{ $t($p->kecamatan) }}</p>
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($sedesa as $o)
                            <li class="flex items-center gap-2">
                                <a href="{{ route('rekrutmen.show', $o->id) }}" wire:navigate class="min-w-0 flex-1 truncate hover:text-bps-blue-700 hover:underline">{{ $o->nama }}</a>
                                @if ($o->direkomendasikan_pada)<x-icon name="star" class="size-3.5 shrink-0 text-bps-green" title="Direkomendasikan" />@endif
                                <span class="size-2 shrink-0 rounded-full {{ ['sudah' => 'bg-bps-blue', 'tidak_eligible' => 'bg-rose-400'][$o->penawaran] ?? 'bg-navy-200' }}" title="{{ $pw[$o->penawaran]['label'] ?? '' }}"></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</div>
