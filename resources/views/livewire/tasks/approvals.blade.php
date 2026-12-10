@php $c = $this->counts; $u = auth()->user(); @endphp
<div>
    <x-page-header title="Persetujuan & verifikasi" subtitle="Batas waktu tinjauan {{ \App\Support\Settings::get('sla_hours') }} jam kerja. Lewat batas, tugas otomatis {{ \App\Support\Settings::get('sla_action') === 'auto_approve' ? 'disetujui sistem' : 'dieskalasi ke pimpinan' }}." />

    <div class="mb-5 flex gap-1 overflow-x-auto">
        @foreach (['review' => ['Hasil kerja', $c['review']], 'pengajuan' => ['Pengajuan mandiri', $c['pengajuan']], 'perpanjangan' => ['Perpanjangan waktu', $c['perpanjangan']], 'delegasi' => ['Alih tugas', $c['delegasi']], 'kolaborator' => ['Usulan kolaborator', $c['kolaborator']], 'terlambat' => ['Belum dikerjakan', $c['terlambat']]] as $k => [$label, $n])
            <button wire:click="$set('tab', '{{ $k }}')" class="tab inline-flex shrink-0 items-center gap-2 {{ $tab === $k ? 'active' : '' }}">{{ $label }}
                @if ($n)<span class="rounded-full bg-bps-orange px-1.5 text-[11px] font-bold text-white">{{ $n }}</span>@endif</button>
        @endforeach
        @if ($u->is_pimpinan)
            <button wire:click="$set('tab', 'semua')" class="tab shrink-0 {{ $tab === 'semua' ? 'active' : '' }}">Semua antrean kantor</button>
        @endif
    </div>

    <div class="space-y-3">
        @if ($tab === 'terlambat')
            <p class="mb-1 text-sm text-navy-500">Tugas yang belum dimulai padahal deadline sudah lewat. <b>Ambil alih</b> memindahkan tugas ke ketua tim; pelaksana awal tetap tercatat tidak menyelesaikannya.</p>
            @forelse ($this->items as $t)
                @php $svc = app(\App\Services\TaskService::class); $to = $svc->takeOverTarget($t, auth()->user()); @endphp
                <article class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5" wire:key="st-{{ $t->id }}">
                    <x-avatar :user="$t->assignee" />
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('tasks.show', $t) }}" wire:navigate class="font-semibold hover:text-bps-blue-700">{{ $t->title }}</a>
                        <p class="mt-0.5 text-sm text-navy-500">{{ $t->assignee->display_name }}{{ $t->collaborators->isNotEmpty() ? ' +'.$t->collaborators->count() : '' }} · {{ $t->code }}{{ $t->team ? ' · '.$t->team->name : '' }}</p>
                        <p class="mt-0.5 text-xs font-semibold text-rose-600">Deadline {{ tgl($t->effectiveDueDate(), 'j M Y') }} · lewat {{ $t->effectiveDueDate()->diffForHumans(null, true) }}, belum dikerjakan</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('tasks.show', $t) }}" wire:navigate class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /> Lihat</a>
                        <button wire:click="takeOver({{ $t->id }})" wire:confirm="Ambil alih tugas ini? Tugas akan dialihkan ke {{ $to->id === auth()->id() ? 'Anda' : $to->display_name }}." class="btn btn-orange btn-sm"><x-icon name="forward" class="size-4" /> Ambil alih{{ $to->id === auth()->id() ? '' : ' → '.$to->display_name }}</button>
                    </div>
                </article>
            @empty
                <div class="card"><x-empty icon="check-circle" title="Tidak ada" text="Tidak ada tugas terlambat yang belum dikerjakan." /></div>
            @endforelse
        @elseif ($tab === 'delegasi')
            @forelse ($this->items as $d)
                <article class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5" wire:key="dl-{{ $d->id }}">
                    <x-avatar :user="$d->from" />
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('tasks.show', $d->task) }}" wire:navigate class="font-semibold hover:text-bps-blue-700">{{ $d->task->title }}</a>
                        <p class="mt-0.5 text-sm text-navy-500"><b class="text-navy-700">{{ $d->from->display_name }}</b> meminta Anda mengambil alih tugas ini · {{ $d->task->code }}{{ $d->task->due_date ? ' · deadline '.tgl($d->task->effectiveDueDate(), 'j M') : '' }}</p>
                        @if ($d->note)<p class="mt-1 text-sm">“{{ $d->note }}”</p>@endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('tasks.show', $d->task) }}" wire:navigate class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /> Lihat</a>
                        <button wire:click="decideDelegation({{ $d->id }}, true)" class="btn btn-green btn-sm"><x-icon name="check" class="size-4" /> Terima</button>
                        <button wire:click="decideDelegation({{ $d->id }}, false)" wire:confirm="Tolak permintaan alih tugas ini?" class="btn btn-danger btn-sm">Tolak</button>
                    </div>
                </article>
            @empty
                <div class="card"><x-empty icon="check-circle" title="Tidak ada permintaan" text="Belum ada pegawai yang mengalihkan tugas kepada Anda." /></div>
            @endforelse
        @elseif ($tab === 'kolaborator')
            @forelse ($this->items as $r)
                <article class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5" wire:key="kb-{{ $r->row->id }}">
                    <x-avatar :user="$r->user" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">{{ $r->user?->display_name }} <span class="font-normal text-navy-500">diusulkan ikut mengerjakan</span></p>
                        <a href="{{ route('tasks.show', $r->task) }}" wire:navigate class="text-sm hover:text-bps-blue-700">{{ $r->task->code }} · {{ $r->task->title }}</a>
                        <p class="mt-0.5 text-xs text-navy-500">Diusulkan oleh {{ $r->by?->display_name }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button wire:click="decideCollaborator({{ $r->task->id }}, {{ $r->user->id }}, true)" class="btn btn-green btn-sm"><x-icon name="check" class="size-4" /> Setujui</button>
                        <button wire:click="decideCollaborator({{ $r->task->id }}, {{ $r->user->id }}, false)" class="btn btn-ghost btn-sm">Tolak</button>
                    </div>
                </article>
            @empty
                <div class="card"><x-empty icon="check-circle" title="Tidak ada usulan" text="Tidak ada usulan kolaborator yang menunggu persetujuan Anda." /></div>
            @endforelse
        @else
        @forelse ($this->items as $t)
            @php $sla = $tab !== 'perpanjangan' ? $this->slaDeadline($t) : null; @endphp
            <article class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5" wire:key="ap-{{ $t->id }}">
                <x-avatar :user="$t->assignee" />
                <div class="min-w-0 flex-1">
                    <a href="{{ route('tasks.show', $t) }}" wire:navigate class="font-semibold hover:text-bps-blue-700">{{ $t->title }}</a>
                    @if ($t->skipped_approval && $t->status === 'review')<span class="chip ml-1 bg-violet-50 text-violet-700 ring-violet-600/20" title="Output diunggah sebelum pengajuan disetujui">Pengajuan belum disetujui</span>@endif
                    <p class="mt-0.5 text-sm text-navy-500">{{ $t->assignee->display_name }} · {{ $t->code }}{{ $t->due_date ? ' · deadline '.tgl($t->effectiveDueDate(), 'j M') : '' }}
                        @if ($tab !== 'perpanjangan') · {{ $t->attachments_count }} lampiran @endif</p>
                    @if ($tab === 'perpanjangan')
                        @php $ext = app(\App\Services\TaskService::class)->pendingExtension($t); @endphp
                        <p class="mt-1 text-sm">Minta sampai <b>{{ tgl($ext['until']) }}</b> (deadline {{ tgl($t->due_date) }}) — {{ $ext['reason'] }}</p>
                    @elseif ($sla)
                        <p class="mt-1 text-xs {{ $sla->isPast() ? 'font-semibold text-rose-600' : 'text-navy-500' }}">
                            Diajukan {{ $t->submitted_at->diffForHumans() }} · batas tinjau {{ $sla->isPast() ? 'terlewati' : $sla->diffForHumans() }}
                            @if ($tab === 'semua') · verifikator {{ $t->verifier?->display_name }} @endif
                        </p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($tab === 'perpanjangan')
                        <button wire:click="decideExtension({{ $t->id }}, true)" class="btn btn-green btn-sm">Setujui</button>
                        <button wire:click="decideExtension({{ $t->id }}, false)" class="btn btn-ghost btn-sm">Tolak</button>
                    @else
                        <a href="{{ route('tasks.show', $t) }}" wire:navigate class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /> Periksa</a>
                        <button wire:click="approve({{ $t->id }})" wire:confirm="Setujui {{ $t->status === 'pengajuan' ? 'pengajuan' : 'hasil kerja' }} ini?" class="btn btn-green btn-sm"><x-icon name="check" class="size-4" /> Setujui</button>
                        <button wire:click="openNote({{ $t->id }}, '{{ $t->status === 'pengajuan' ? 'reject' : 'revise' }}')" class="btn btn-sm {{ $t->status === 'pengajuan' ? 'btn-danger' : 'btn-orange' }}">{{ $t->status === 'pengajuan' ? 'Tolak' : 'Revisi' }}</button>
                        @if ($t->status === 'review' && $t->skipped_approval)<button wire:click="openNote({{ $t->id }}, 'reject')" class="btn btn-danger btn-sm">Tolak</button>@endif
                    @endif
                </div>
            </article>
        @empty
            <div class="card"><x-empty icon="check-circle" title="Semua beres" text="Tidak ada yang menunggu tindakan Anda di sini." /></div>
        @endforelse
        @endif
    </div>

    <x-modal :show="(bool) $noteFor" close="$set('noteFor', null)" :title="$noteType === 'reject' ? 'Tolak pengajuan' : 'Minta revisi'">
        <label class="label">{{ $noteType === 'reject' ? 'Alasan penolakan' : 'Apa yang perlu diperbaiki?' }}</label>
        <textarea wire:model="note" rows="4" class="input @error('note') input-error @enderror"></textarea>
        @error('note') <p class="error">{{ $message }}</p> @enderror
        @if ($noteType !== 'reject')
            <label class="label mt-4" for="ap-rev-deadline">Deadline revisi</label>
            <input id="ap-rev-deadline" wire:model="revisionDeadline" type="date" min="{{ today()->toDateString() }}" class="input @error('revisionDeadline') input-error @enderror">
            @error('revisionDeadline') <p class="error">{{ $message }}</p> @enderror
            <p class="hint">Bila lebih lama dari deadline tugas, deadline ikut diperpanjang agar pelaksana tidak terhitung terlambat.</p>
        @endif
        <x-slot:footer>
            <button wire:click="$set('noteFor', null)" class="btn btn-ghost">Batal</button>
            <button wire:click="submitNote" class="btn {{ $noteType === 'reject' ? 'btn-danger' : 'btn-orange' }}">Kirim</button>
        </x-slot:footer>
    </x-modal>
</div>
