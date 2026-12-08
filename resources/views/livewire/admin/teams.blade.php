<div>
    <x-page-header title="Kelola tim" subtitle="Seret pegawai dari daftar kiri ke kolom tim, atau klik “Pilih anggota” untuk mencentang pegawai. Klik bintang untuk menetapkan ketua tim. Subtim ditampilkan setelah tim utamanya.">
        <x-slot:actions>
            <div class="flex rounded-xl bg-navy-50 p-1" title="Perilaku saat menyeret antar tim">
                <button wire:click="$set('mode', 'move')" class="tab {{ $mode === 'move' ? 'active' : '' }}">Pindahkan</button>
                <button wire:click="$set('mode', 'copy')" class="tab {{ $mode === 'copy' ? 'active' : '' }}">Salin (multi-tim)</button>
            </div>
            <button wire:click="create" class="btn btn-blue"><x-icon name="plus" class="size-4" /> Tim baru</button>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-col gap-5 lg:flex-row">
        {{-- Daftar pegawai --}}
        <aside class="card flex shrink-0 flex-col lg:sticky lg:top-24 lg:max-h-[calc(100dvh-8rem)] lg:w-72">
            <div class="border-b border-line p-3">
                <p class="mb-2 px-1 text-sm font-bold">Pegawai ({{ $this->pool->count() }})</p>
                <input wire:model.live.debounce.250ms="poolSearch" type="search" placeholder="Cari…" class="input py-2">
                <p class="mt-2 px-1 text-xs text-navy-500">Belum punya tim ditandai titik oranye. Seret kartu tim ke sini untuk mengeluarkan.</p>
            </div>
            <div class="max-h-80 min-h-24 flex-1 space-y-1 overflow-y-auto p-2 lg:max-h-none"
                 wire:sort="moveMember" wire:sort:group="members" wire:sort:group-id="pool">
                @foreach ($this->pool as $p)
                    <div wire:key="pool-{{ $p->id }}" wire:sort:item="{{ $p->id }}"
                         class="flex cursor-grab items-center gap-2.5 rounded-xl border border-transparent bg-white px-2 py-1.5 hover:border-line active:cursor-grabbing">
                        <x-icon name="grip" class="size-4 text-navy-300" />
                        <x-avatar :user="$p" size="xs" />
                        <span class="min-w-0 flex-1 truncate text-sm">{{ $p->display_name }}</span>
                        @if ($p->teams_count === 0)<span class="size-2 rounded-full bg-bps-orange" title="Belum punya tim"></span>@else<span class="text-[11px] text-navy-300">{{ $p->teams_count }} tim</span>@endif
                    </div>
                @endforeach
            </div>
        </aside>

        {{-- Kolom tim --}}
        <div class="grid flex-1 content-start gap-4 sm:grid-cols-2 2xl:grid-cols-3">
            @foreach ($this->teams as $team)
                <section wire:key="team-col-{{ $team->id }}" class="card flex flex-col overflow-hidden {{ $team->is_active ? '' : 'opacity-60' }} {{ $team->parent_id ? 'border-dashed' : '' }}">
                    <div class="h-1.5 {{ $team->color() }}"></div>
                    <header class="flex items-start gap-2 px-4 pt-3 pb-2">
                        <div class="min-w-0 flex-1">
                            <h2 class="flex items-center gap-2 font-bold">{{ $team->name }}
                                @if ($team->parent_id)<span class="chip bg-violet-50 text-violet-700 ring-violet-600/20">Subtim</span>@else<span class="chip bg-navy-50 text-navy-500 ring-line">Utama</span>@endif
                                @unless ($team->is_active)<span class="chip bg-slate-100 text-slate-500 ring-slate-300">Nonaktif</span>@endunless
                            </h2>
                            @if ($team->parent)<p class="text-xs font-medium text-violet-700">di bawah {{ $team->parent->name }}</p>@elseif ($team->asal_id)<p class="text-xs text-navy-500">pecahan dari {{ $this->teams->firstWhere('id', $team->asal_id)?->name }}</p>@endif
                            <p class="text-xs text-navy-500">{{ $team->members->count() }} anggota · {{ $team->tasks_count }} tugas · ketua: {{ $team->members->where('pivot.role', 'ketua')->pluck('display_name')->join(', ') ?: 'belum ada' }}</p>
                        </div>
                        <div x-data="{ m: false }" class="relative">
                            <button @click="m = !m" class="btn btn-quiet p-1" aria-label="Opsi tim"><x-icon name="dots" class="size-5" /></button>
                            <div x-show="m" x-cloak @click.outside="m = false" class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-line bg-white p-1 text-sm shadow-xl">
                                <button wire:click="edit({{ $team->id }})" class="w-full rounded-lg px-3 py-2 text-left hover:bg-navy-50">Ubah nama & warna</button>
                                @if ($team->parent_id)<button wire:click="jadikanUtama({{ $team->id }})" wire:confirm="Jadikan {{ $team->name }} tim utama? Anggota, ketua, dan tugasnya tetap; tim ini tidak lagi di bawah {{ $team->parent?->name }}." class="w-full rounded-lg px-3 py-2 text-left font-medium text-violet-700 hover:bg-violet-50">Jadikan tim utama</button>@endif
                                <button wire:click="bukaPindah({{ $team->id }})" class="w-full rounded-lg px-3 py-2 text-left hover:bg-navy-50">Pindahkan tugas tim ({{ $team->tasks_count }})</button>
                                <button wire:click="shiftTeam({{ $team->id }}, -1)" class="w-full rounded-lg px-3 py-2 text-left hover:bg-navy-50">Geser ke depan</button>
                                <button wire:click="shiftTeam({{ $team->id }}, 1)" class="w-full rounded-lg px-3 py-2 text-left hover:bg-navy-50">Geser ke belakang</button>
                                <button wire:click="toggleActive({{ $team->id }})" class="w-full rounded-lg px-3 py-2 text-left hover:bg-navy-50">{{ $team->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                <button wire:click="$set('confirmDeleteId', {{ $team->id }})" class="w-full rounded-lg px-3 py-2 text-left text-rose-600 hover:bg-rose-50">Hapus tim</button>
                            </div>
                        </div>
                    </header>
                    <div class="min-h-28 flex-1 space-y-1 bg-paper/50 p-2" wire:sort="moveMember" wire:sort:group="members" wire:sort:group-id="{{ $team->id }}">
                        @forelse ($team->members as $m)
                            @php $leader = $m->pivot->role === 'ketua'; @endphp
                            <div wire:key="tm-{{ $team->id }}-{{ $m->id }}" wire:sort:item="{{ $team->id * \App\Livewire\Admin\Teams::KEY + $m->id }}"
                                 class="group flex cursor-grab items-center gap-2.5 rounded-xl border bg-white px-2 py-1.5 active:cursor-grabbing {{ $leader ? 'border-bps-orange/40' : 'border-line' }}">
                                <x-icon name="grip" class="size-4 text-navy-300" />
                                <x-avatar :user="$m" size="xs" />
                                <span class="min-w-0 flex-1 truncate text-sm {{ $leader ? 'font-semibold' : '' }}">{{ $m->display_name }}</span>
                                <button wire:sort:ignore wire:click="toggleLeader({{ $team->id }}, {{ $m->id }})" title="{{ $leader ? 'Cabut ketua' : 'Jadikan ketua' }}"
                                        class="rounded-md p-0.5 {{ $leader ? 'text-bps-orange' : 'text-navy-100 group-hover:text-navy-300' }} hover:text-bps-orange">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="{{ $leader ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.6"><path stroke-linejoin="round" d="M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z"/></svg>
                                </button>
                                <button wire:sort:ignore wire:click="removeMember({{ $team->id }}, {{ $m->id }})" class="hidden rounded-md p-0.5 text-navy-300 group-hover:block hover:text-rose-600" title="Keluarkan"><x-icon name="x" class="size-4" /></button>
                            </div>
                        @empty
                            <div wire:sort:ignore class="grid h-24 place-items-center rounded-xl border-2 border-dashed border-navy-100 text-xs text-navy-300">Seret pegawai ke sini</div>
                        @endforelse
                    </div>
                    <div class="border-t border-line p-2">
                        <button wire:click="bukaPilih({{ $team->id }})" class="btn btn-sm w-full bg-white text-navy-700 ring-[1.5px] ring-line ring-inset hover:bg-navy-50"><x-icon name="check-circle" class="size-4" /> Pilih anggota (ceklis)</button>
                    </div>
                </section>
            @endforeach
        </div>
    </div>

    {{-- Pindahkan tugas tim --}}
    @if ($mvFrom)
        @php
            $asal = $this->teams->firstWhere('id', $mvFrom);
            $list = $this->mvTasks;
            $semuaTercentang = $list->isNotEmpty() && $list->every(fn ($t) => in_array((string) $t->id, $mvPilih, true));
            $st = \App\Models\Task::STATUSES;
        @endphp
        <x-modal :show="true" close="tutupPindah" :title="'Pindahkan tugas · '.($asal?->name ?? '')" width="max-w-[960px]">
            <p class="mb-3 text-sm text-navy-600">Tugas tidak dihapus: kode, riwayat, lampiran, dan statusnya tetap. Tim tujuan otomatis disarankan bila pelaksananya hanya anggota satu tim lain. Verifikator tugas yang masih berjalan disesuaikan dengan tim baru.</p>
            <div class="mb-3 flex flex-col gap-2 lg:flex-row lg:items-center">
                <input wire:model.live.debounce.300ms="mvSearch" type="search" placeholder="Cari judul, kode, atau pelaksana…" class="input flex-1 py-2" aria-label="Cari tugas">
                <div class="flex rounded-xl bg-navy-50 p-1">
                    @foreach (['semua' => 'Semua', 'aktif' => 'Berjalan', 'selesai' => 'Selesai/batal'] as $k => $l)
                        <button wire:click="$set('mvStatus', '{{ $k }}')" class="tab {{ $mvStatus === $k ? 'active' : '' }}">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            <div class="mb-3 flex flex-col gap-2 rounded-xl bg-paper p-3 sm:flex-row sm:items-center">
                <span class="text-sm font-medium">{{ count($mvPilih) }} dicentang →</span>
                <select wire:model="mvMassal" class="input flex-1 py-2" aria-label="Tim tujuan massal">
                    <option value="">Pilih tim tujuan untuk yang dicentang…</option>
                    @foreach ($this->mvTargets as $tt)<option value="{{ $tt->id }}">{{ $tt->parent_id ? '— ' : '' }}{{ $tt->name }}</option>@endforeach
                </select>
                <button wire:click="mvTerapkanMassal" class="btn btn-sm bg-white text-navy-700 ring-[1.5px] ring-line ring-inset hover:bg-navy-50">Terapkan</button>
                <button wire:click="mvPilihBersaran" class="btn btn-sm bg-white text-navy-700 ring-[1.5px] ring-line ring-inset hover:bg-navy-50" title="Centang semua tugas yang sudah punya saran tim tujuan">Centang yang bersaran</button>
            </div>
            <div class="max-h-[50vh] overflow-auto rounded-xl border border-line">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-white text-left text-xs text-navy-500 shadow-[0_1px_0_var(--color-line)]">
                        <tr>
                            <th class="w-10 px-3 py-2"><input type="checkbox" class="checkbox" @checked($semuaTercentang) wire:click="mvPilihSemua({{ $semuaTercentang ? 'false' : 'true' }})" aria-label="Centang semua"></th>
                            <th class="px-2 py-2">Tugas</th>
                            <th class="hidden px-2 py-2 sm:table-cell">Pelaksana</th>
                            <th class="w-56 px-2 py-2">Tim tujuan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($list as $t)
                            <tr wire:key="mv-{{ $t->id }}" class="{{ in_array((string) $t->id, $mvPilih, true) ? 'bg-bps-blue-50/50' : '' }}">
                                <td class="px-3 py-2"><input type="checkbox" class="checkbox" value="{{ $t->id }}" wire:model.live="mvPilih"></td>
                                <td class="px-2 py-2">
                                    <span class="block font-medium leading-snug">{{ $t->title }}</span>
                                    <span class="text-xs text-navy-500">{{ $t->code }} · {{ $st[$t->status]['label'] ?? $t->status }}{{ $t->due_date ? ' · deadline '.tgl($t->due_date) : '' }}</span>
                                    <span class="block text-xs text-navy-500 sm:hidden">{{ $t->assignee?->display_name ?? '–' }}</span>
                                </td>
                                <td class="hidden px-2 py-2 text-navy-700 sm:table-cell">{{ $t->assignee?->display_name ?? '–' }}</td>
                                <td class="px-2 py-2">
                                    <select wire:model.live="mvTujuan.{{ $t->id }}" class="input py-1.5 text-sm {{ ($mvTujuan[$t->id] ?? '') === '' ? 'text-navy-400' : '' }}" aria-label="Tim tujuan {{ $t->code }}">
                                        <option value="">— pilih —</option>
                                        @foreach ($this->mvTargets as $tt)<option value="{{ $tt->id }}">{{ $tt->parent_id ? '— ' : '' }}{{ $tt->name }}</option>@endforeach
                                    </select>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-8 text-center text-navy-500">Tidak ada tugas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-slot:footer>
                <button wire:click="tutupPindah" class="btn btn-ghost">Tutup</button>
                <button wire:click="simpanPindah" wire:confirm="Pindahkan tugas yang dicentang ke tim tujuannya?" class="btn btn-blue" wire:loading.attr="disabled" wire:target="simpanPindah">Pindahkan {{ count($mvPilih) }} tugas</button>
            </x-slot:footer>
        </x-modal>
    @endif

    {{-- Pilih anggota dengan ceklis --}}
    @if ($pilihTeamId)
        @php $pt = $this->teams->firstWhere('id', $pilihTeamId); $kand = $this->pilihKandidat; $terpilihTampil = $kand->whereIn('id', array_map('intval', $pilih))->count(); @endphp
        <x-modal :show="true" close="tutupPilih" :title="'Pilih anggota · '.($pt?->name ?? '')" width="max-w-[640px]">
            <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                <input wire:model.live.debounce.250ms="pilihSearch" type="search" placeholder="Cari nama / jabatan…" class="input flex-1 py-2" aria-label="Cari pegawai">
                <label class="flex shrink-0 cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm font-medium">
                    <input type="checkbox" class="checkbox" @checked($kand->count() && $terpilihTampil === $kand->count())
                           wire:click="pilihSemua({{ $kand->count() && $terpilihTampil === $kand->count() ? 'false' : 'true' }})">
                    Centang semua{{ $pilihSearch ? ' (hasil cari)' : '' }}
                </label>
            </div>
            <p class="mb-2 text-xs text-navy-500">{{ count($pilih) }} pegawai dicentang. Pegawai yang dicentang menjadi anggota; yang tidak dicentang dikeluarkan dari tim ini. Ketua tim tetap ditandai bintang.</p>
            <div class="max-h-[50vh] divide-y divide-line overflow-y-auto rounded-xl border border-line">
                @forelse ($kand as $p)
                    @php $isKetua = $pt?->members->firstWhere('id', $p->id)?->pivot->role === 'ketua'; $lain = $p->teams->where('id', '!=', $pilihTeamId)->pluck('name'); @endphp
                    <label wire:key="pl-{{ $p->id }}" class="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-navy-50/60">
                        <input type="checkbox" class="checkbox" value="{{ $p->id }}" wire:model.live="pilih">
                        <x-avatar :user="$p" size="xs" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{ $p->display_name }} @if ($isKetua)<span class="text-bps-orange" title="Ketua tim">★</span>@endif</span>
                            <span class="block truncate text-xs text-navy-500">{{ $lain->isNotEmpty() ? $lain->join(', ') : 'Belum punya tim lain' }}</span>
                        </span>
                    </label>
                @empty
                    <p class="px-3 py-6 text-center text-sm text-navy-500">Pegawai tidak ditemukan.</p>
                @endforelse
            </div>
            <x-slot:footer>
                <button wire:click="tutupPilih" class="btn btn-ghost">Batal</button>
                <button wire:click="simpanPilih" class="btn btn-blue" wire:loading.attr="disabled" wire:target="simpanPilih">Simpan anggota</button>
            </x-slot:footer>
        </x-modal>
    @endif

    <x-modal :show="$showForm" close="$set('showForm', false)" :title="$editId ? 'Ubah tim' : 'Tim baru'">
        <form wire:submit="save" id="team-form" class="space-y-4">
            <div><label class="label">Nama tim</label><input wire:model="name" class="input @error('name') input-error @enderror" placeholder="mis. Tim Sensus Ekonomi 2026">@error('name')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label">Warna</label>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Models\Team::COLORS as $k => $c)
                        <button type="button" wire:click="$set('color', '{{ $k }}')" class="size-9 rounded-xl {{ $c['bg'] }} {{ $color === $k ? 'ring-2 ring-navy-900 ring-offset-2' : '' }}" aria-label="{{ $k }}"></button>
                    @endforeach
                </div></div>
            <div><label class="label">Deskripsi</label><textarea wire:model="description" rows="2" class="input"></textarea></div>
            <div><label class="label">Di bawah tim utama (opsional)</label>
                <select wire:model="parent_id" class="input @error('parent_id') input-error @enderror">
                    <option value="">— Tim utama (tidak bernaung) —</option>
                    @foreach ($this->mainTeams as $mt)@if ($mt->id !== $editId)<option value="{{ $mt->id }}">Subtim dari {{ $mt->name }}</option>@endif @endforeach
                </select>
                @error('parent_id')<p class="error">{{ $message }}</p>@enderror
                <p class="hint">Ketua subtim harus anggota tim utamanya; ketua tim utama juga boleh menjadi ketua subtim.</p></div>
        </form>
        <x-slot:footer>
            <button wire:click="$set('showForm', false)" class="btn btn-ghost">Batal</button>
            <button type="submit" form="team-form" class="btn btn-blue">Simpan</button>
        </x-slot:footer>
    </x-modal>

    <x-modal :show="(bool) $confirmDeleteId" close="$set('confirmDeleteId', null)" title="Hapus tim?" subtitle="Anggota dikeluarkan dari tim ini. Tim utama hanya bisa dihapus bila tidak punya subtim dan tidak punya tugas; tugas subtim dikembalikan ke tim utamanya.">
        <x-slot:footer>
            <button wire:click="$set('confirmDeleteId', null)" class="btn btn-ghost">Batal</button>
            <button wire:click="delete" class="btn btn-danger">Hapus</button>
        </x-slot:footer>
    </x-modal>
</div>
