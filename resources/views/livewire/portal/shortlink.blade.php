<div>
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Shortlink BPS</h1>
            <p class="mt-1 text-navy-500">Pendekkan tautan panjang menjadi <b>{{ $domain }}/…</b> resmi kantor. Link yang dilampirkan di tugas otomatis dipendekkan.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if (auth()->user()->is_admin && $aktif)
                <button wire:click="cekToken" class="btn btn-ghost"><x-icon name="key" class="size-4" /> Cek token</button>
            @endif
            <a href="https://{{ $domain }}/-/app" target="_blank" rel="noopener" class="btn btn-ghost"><x-icon name="external" class="size-4" /> Buka {{ $domain }}</a>
        </div>
    </div>

    @unless ($aktif)
        <div class="card mb-6 flex items-start gap-3 border-l-4 border-amber-400 p-5">
            <x-icon name="alert" class="mt-0.5 size-5 shrink-0 text-amber-600" />
            <div class="text-sm">
                <p class="font-semibold">Layanan shortlink belum diaktifkan.</p>
                <p class="mt-1 text-navy-600">Admin perlu mengisi <code class="rounded bg-navy-50 px-1">SBPS_TOKEN</code> di file <code class="rounded bg-navy-50 px-1">.env</code> server (token dari {{ $domain }}/-/app/tokens dengan izin links:read &amp; links:write). Sampai saat itu link lampiran tugas disimpan apa adanya.</p>
            </div>
        </div>
    @endunless

    @if ($galat)
        <div class="card mb-6 flex items-center gap-3 border-l-4 border-rose-400 p-4 text-sm">
            <x-icon name="alert" class="size-5 shrink-0 text-rose-600" />
            <span class="flex-1">{{ $galat }}</span>
            <button wire:click="muatUlang" class="btn btn-sm btn-ghost">Coba lagi</button>
        </div>
    @endif

    {{-- Metrik --}}
    @php $m = $this->metrik; @endphp
    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([['Total shortlink', $m['total'], 'link', 'text-bps-blue-700 bg-bps-blue-50'], ['Link aktif', $m['aktif'], 'check-circle', 'text-bps-green-700 bg-bps-green-50'], ['Berpassword', $m['password'], 'lock', 'text-amber-700 bg-amber-50'], ['Total klik', number_format($m['klik'], 0, ',', '.'), 'chart', 'text-violet-700 bg-violet-50']] as [$l, $v, $ic, $c])
            <div class="card flex items-center gap-3 p-4">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $c }}"><x-icon :name="$ic" class="size-5" /></span>
                <span class="min-w-0"><span class="block text-2xl font-extrabold tabular-nums">{{ $v }}</span><span class="block truncate text-xs text-navy-500">{{ $l }}</span></span>
            </div>
        @endforeach
    </div>

    {{-- Buat + hasil --}}
    <div class="mb-6 grid gap-5 lg:grid-cols-[1fr_22rem]">
        <form wire:submit="buat" class="card min-w-0 p-5 sm:p-6" @if (! $aktif) inert @endif>
            <h2 class="mb-4 text-lg font-bold">Buat shortlink baru</h2>
            <label class="label" for="sl-target">URL tujuan</label>
            <input id="sl-target" wire:model="target" type="text" inputmode="url" placeholder="https://" class="input @error('target') input-error @enderror" autocomplete="off">
            @error('target') <p class="error">{{ $message }}</p> @enderror

            <label class="label mt-4" for="sl-keyword">Shortlink <span class="font-normal text-navy-500">(opsional)</span></label>
            <div class="flex items-stretch overflow-hidden rounded-xl ring-[1.5px] ring-line focus-within:ring-bps-blue @error('keyword') !ring-rose-500 @enderror">
                <span class="flex items-center bg-navy-50 px-3 text-sm font-medium text-navy-600">{{ $domain }}/</span>
                <input id="sl-keyword" wire:model="keyword" type="text" placeholder="Kosongkan = otomatis" class="w-0 min-w-0 flex-1 border-0 bg-white px-3 py-2.5 text-sm outline-none focus:ring-0" autocomplete="off">
            </div>
            @error('keyword') <p class="error">{{ $message }}</p> @enderror

            <label class="label mt-4" for="sl-judul">Judul <span class="font-normal text-navy-500">(opsional)</span></label>
            <input id="sl-judul" wire:model="judul" type="text" maxlength="255" class="input @error('judul') input-error @enderror" placeholder="mis. Form Pendaftaran Petugas SPKRT 2027">
            @error('judul') <p class="error">{{ $message }}</p> @enderror

            <label class="mt-4 flex cursor-pointer items-center gap-2 text-sm font-medium">
                <input type="checkbox" class="checkbox" wire:model.live="pakaiPassword"> Lindungi dengan password
            </label>
            @if ($pakaiPassword)
                <input wire:model="password" type="password" placeholder="Minimal 8 karakter" class="input mt-2 @error('password') input-error @enderror" autocomplete="new-password">
                @error('password') <p class="error">{{ $message }}</p> @enderror
                <p class="hint">Minimal 8 karakter, gabungan minimal 3 dari: huruf besar, huruf kecil, angka, simbol.</p>
            @endif

            <button class="btn btn-blue mt-5" wire:loading.attr="disabled" wire:target="buat">
                <span wire:loading.remove wire:target="buat">Buat link</span><span wire:loading wire:target="buat">Membuat…</span>
            </button>
        </form>

        <section class="card flex min-w-0 flex-col p-5 sm:p-6" x-data="{ ok: false }">
            <h2 class="mb-3 text-lg font-bold">Hasil</h2>
            @if ($hasil)
                <div class="flex flex-1 flex-col gap-3">
                    <div class="rounded-2xl bg-bps-blue-50 p-4">
                        <p class="text-xs font-semibold text-bps-blue-700">Shortlink siap dibagikan</p>
                        <a href="{{ $hasil['short_url'] }}" target="_blank" rel="noopener" class="mt-1 block text-lg font-extrabold break-words text-navy-900 hover:underline">{{ preg_replace('#^https?://#', '', $hasil['short_url']) }}</a>
                    </div>
                    <p class="text-xs break-all text-navy-500">→ {{ $hasil['target_url'] }}</p>
                    @if ($hasil['has_password'])<p class="text-xs font-medium text-amber-700">Dilindungi password.</p>@endif
                    <button type="button" class="btn btn-blue mt-auto" @click="navigator.clipboard.writeText(@js($hasil['short_url'])); ok = true; setTimeout(() => ok = false, 1800)">
                        <x-icon name="clip" class="size-4" /> <span x-text="ok ? 'Tersalin!' : 'Salin tautan'">Salin tautan</span>
                    </button>
                </div>
            @else
                <div class="grid flex-1 place-items-center rounded-2xl border-2 border-dashed border-navy-100 p-6 text-center text-sm text-navy-400">
                    <span><x-icon name="link" class="mx-auto mb-2 size-7" />Shortlink yang dibuat akan muncul di sini, siap disalin.</span>
                </div>
            @endif
        </section>
    </div>

    {{-- Daftar --}}
    @php $d = $this->daftar; @endphp
    <section class="card">
        <div class="flex flex-col gap-3 border-b border-line p-4 sm:p-5 lg:flex-row lg:items-center">
            <h2 class="text-lg font-bold whitespace-nowrap lg:mr-auto">Daftar shortlink</h2>
            <div class="relative lg:w-64">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-navy-300" />
                <input wire:model.live.debounce.250ms="search" type="search" placeholder="Cari shortlink, judul, atau URL" class="input py-2 pl-9" aria-label="Cari shortlink"
                       x-on:keydown.window.slash="if (! ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $el.focus() }">
            </div>
            <div class="flex flex-wrap gap-2">
                <div class="flex rounded-xl bg-navy-50 p-1">
                    @foreach (['semua' => 'Semua', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $k => $l)
                        <button wire:click="$set('status', '{{ $k }}')" class="tab {{ $status === $k ? 'active' : '' }}">{{ $l }}</button>
                    @endforeach
                </div>
                <select wire:model.live="urut" class="input w-auto py-2" aria-label="Urutkan">
                    <option value="terbaru">Terbaru</option><option value="klik">Klik terbanyak</option><option value="keyword">Shortlink A–Z</option>
                </select>
                <select wire:model.live="milik" class="input w-auto py-2" aria-label="Pembuat">
                    <option value="semua">Semua pembuat</option><option value="saya">Buatan saya</option>
                </select>
                <button wire:click="muatUlang" class="btn btn-ghost px-2.5" title="Muat ulang dari {{ $domain }}"><x-icon name="rotate" class="size-4" /></button>
            </div>
        </div>

        @if (! $d['total'])
            <p class="px-5 py-10 text-center text-sm text-navy-500">{{ $search || $status !== 'semua' || $milik !== 'semua' ? 'Tidak ada shortlink yang cocok.' : 'Belum ada shortlink.' }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-navy-500">
                        <tr class="border-b border-line">
                            <th class="px-5 py-3">Shortlink</th>
                            <th class="hidden px-3 py-3 md:table-cell">Judul &amp; tujuan</th>
                            <th class="px-3 py-3 text-right">Klik</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="hidden px-3 py-3 xl:table-cell">Dibuat oleh</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($d['rows'] as $l)
                            @php $c = $this->catatan->get($l['id']); $boleh = $this->bolehUbah($l); @endphp
                            <tr wire:key="sl-{{ $l['id'] }}" class="align-top hover:bg-navy-50/40">
                                <td class="min-w-[15rem] px-5 py-3" x-data="{ ok: false }">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ $l['short_url'] }}" target="_blank" rel="noopener" class="font-semibold break-words text-bps-blue-700 hover:underline">{{ preg_replace('#^https?://#', '', $l['short_url']) }}</a>
                                        <button type="button" class="shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold text-navy-700 ring-1 ring-line ring-inset hover:bg-navy-50" @click="navigator.clipboard.writeText(@js($l['short_url'])); ok = true; setTimeout(() => ok = false, 1500)" x-text="ok ? 'Tersalin' : 'Salin'">Salin</button>
                                    </div>
                                    <p class="mt-1 truncate text-xs text-navy-500 md:hidden" title="{{ $l['target_url'] }}">{{ $l['title'] ?: $l['target_url'] }}</p>
                                </td>
                                <td class="hidden max-w-md px-3 py-3 md:table-cell">
                                    @if ($l['title'])<p class="truncate font-medium">{{ $l['title'] }}</p>@endif
                                    <a href="{{ $l['target_url'] }}" target="_blank" rel="noopener" class="block truncate text-xs text-navy-500 hover:underline" title="{{ $l['target_url'] }}">{{ $l['target_url'] }}</a>
                                </td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ number_format($l['clicks'], 0, ',', '.') }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <span class="chip {{ $l['is_active'] ? 'bg-bps-green-50 text-bps-green-700 ring-bps-green/40' : 'bg-navy-50 text-navy-500 ring-line' }}">{{ $l['is_active'] ? 'Aktif' : 'Nonaktif' }}</span>
                                        @if ($l['has_password'])<span class="chip bg-amber-50 text-amber-700 ring-amber-600/25">Password</span>@endif
                                    </div>
                                </td>
                                <td class="hidden px-3 py-3 text-xs text-navy-600 xl:table-cell">
                                    @if ($c)
                                        {{ $c->user?->display_name ?? '–' }}
                                        @if ($c->task)<a href="{{ route('tasks.show', $c->task_id) }}" wire:navigate class="block text-navy-400 hover:underline">{{ $c->task->code }}</a>@endif
                                    @else
                                        <span class="text-navy-400">di luar PANTAU</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">
                                    @if ($boleh)
                                        <button wire:click="bukaUbah('{{ $l['id'] }}')" class="btn btn-sm btn-orange">Ubah</button>
                                        <button wire:click="bukaHapus('{{ $l['id'] }}')" class="btn btn-quiet btn-sm p-1.5 hover:text-rose-600" title="Hapus"><x-icon name="trash" class="size-4" /></button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between border-t border-line px-5 py-3 text-xs text-navy-500">
                <span>{{ ($halaman - 1) * $perHal + 1 }}–{{ min($halaman * $perHal, $d['total']) }} dari {{ $d['total'] }}</span>
                @if ($d['last'] > 1)
                    <span class="flex items-center gap-1">
                        <button wire:click="$set('halaman', {{ $halaman - 1 }})" @disabled($halaman <= 1) class="btn btn-sm btn-ghost px-2 disabled:opacity-40" aria-label="Sebelumnya"><x-icon name="chevron-left" class="size-4" /></button>
                        <span class="px-2 font-semibold text-navy-700">{{ $halaman }} / {{ $d['last'] }}</span>
                        <button wire:click="$set('halaman', {{ $halaman + 1 }})" @disabled($halaman >= $d['last']) class="btn btn-sm btn-ghost px-2 disabled:opacity-40" aria-label="Berikutnya"><x-icon name="chevron-right" class="size-4" /></button>
                    </span>
                @endif
            </div>
        @endif
    </section>

    {{-- Modal ubah --}}
    @if ($eId)
        <x-modal :show="true" close="tutupUbah" title="Ubah shortlink" width="max-w-[560px]">
            <div x-data="{ awal: @js($eKeyword) }">
                <label class="label" for="e-kw">Shortlink</label>
                <div class="flex items-stretch overflow-hidden rounded-xl ring-[1.5px] ring-line focus-within:ring-bps-blue @error('eKeyword') !ring-rose-500 @enderror">
                    <span class="flex items-center bg-navy-50 px-3 text-sm font-medium text-navy-600">{{ $domain }}/</span>
                    <input id="e-kw" wire:model="eKeyword" x-ref="kw" type="text" class="min-w-0 flex-1 border-0 bg-white px-3 py-2.5 text-sm outline-none focus:ring-0">
                </div>
                @error('eKeyword') <p class="error">{{ $message }}</p> @enderror
                <p class="mt-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800" x-show="$wire.eKeyword.trim() !== awal" x-cloak>
                    Mengganti shortlink membuat alamat lama <b>{{ $domain }}/<span x-text="awal"></span></b> langsung tidak berfungsi.
                </p>

                <label class="label mt-4" for="e-target">URL tujuan</label>
                <input id="e-target" wire:model="eTarget" type="text" class="input @error('eTarget') input-error @enderror">
                @error('eTarget') <p class="error">{{ $message }}</p> @enderror

                <label class="label mt-4" for="e-judul">Judul</label>
                <input id="e-judul" wire:model="eJudul" type="text" maxlength="255" class="input @error('eJudul') input-error @enderror">
                @error('eJudul') <p class="error">{{ $message }}</p> @enderror

                <label class="mt-4 flex cursor-pointer items-center gap-2 text-sm font-medium">
                    <input type="checkbox" class="checkbox" wire:model="eAktif"> Link aktif
                </label>
                @php $el = collect($this->semua)->first(fn ($x) => (string) $x['id'] === $eId); @endphp
                @if ($el && $el['has_password'])
                    <label class="mt-2 flex cursor-pointer items-center gap-2 text-sm font-medium">
                        <input type="checkbox" class="checkbox" wire:model="eHapusPassword"> Hapus password
                    </label>
                @endif
                <label class="label mt-4" for="e-pw">{{ $el && $el['has_password'] ? 'Ganti password' : 'Pasang password' }} <span class="font-normal text-navy-500">(opsional)</span></label>
                <input id="e-pw" wire:model="ePassword" type="password" class="input @error('ePassword') input-error @enderror" autocomplete="new-password" placeholder="Kosongkan bila tidak diubah">
                @error('ePassword') <p class="error">{{ $message }}</p> @enderror
            </div>
            <x-slot:footer>
                <button wire:click="tutupUbah" class="btn btn-ghost">Batal</button>
                <button wire:click="simpanUbah" class="btn btn-blue" wire:loading.attr="disabled" wire:target="simpanUbah">Simpan</button>
            </x-slot:footer>
        </x-modal>
    @endif

    {{-- Modal hapus --}}
    @if ($hapusId)
        @php $hl = collect($this->semua)->first(fn ($x) => (string) $x['id'] === $hapusId); @endphp
        <x-modal :show="true" close="$set('hapusId', null)" title="Hapus shortlink?" width="max-w-[480px]">
            <p class="text-sm">Shortlink <b>{{ $domain }}/{{ $hl['keyword'] ?? '' }}</b> akan dihapus permanen dari {{ $domain }} dan tidak bisa dibuka lagi.</p>
            @if (\App\Models\TaskAttachment::where('sbps_link_id', $hl['id'] ?? 0)->exists())
                <p class="mt-2 text-sm text-navy-600">Lampiran tugas yang memakai link ini akan kembali memakai URL aslinya.</p>
            @endif
            <x-slot:footer>
                <button wire:click="$set('hapusId', null)" class="btn btn-ghost">Batal</button>
                <button wire:click="hapus" class="btn btn-danger" wire:loading.attr="disabled" wire:target="hapus">Hapus permanen</button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
