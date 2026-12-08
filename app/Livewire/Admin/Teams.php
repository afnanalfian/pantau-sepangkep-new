<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\Toasts;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Kelola Tim')]
class Teams extends Component
{
    use Toasts;

    public string $mode = 'move'; // move | copy

    public string $poolSearch = '';

    public bool $showForm = false;

    public ?int $editId = null;

    public string $name = '';

    public string $color = 'blue';

    public string $description = '';

    public ?int $parent_id = null;

    public ?int $confirmDeleteId = null;

    // ---- Pindahkan tugas tim ----
    public ?int $mvFrom = null;

    public string $mvStatus = 'semua'; // semua | aktif | selesai

    public string $mvSearch = '';

    /** @var array<int,string> tugas yang dicentang */
    public array $mvPilih = [];

    /** @var array<int|string,string> taskId => teamId tujuan */
    public array $mvTujuan = [];

    public string $mvMassal = '';

    // ---- Pilih anggota dengan ceklis ----
    public ?int $pilihTeamId = null;

    public array $pilih = [];

    public string $pilihSearch = '';

    #[Computed]
    public function teams()
    {
        // Tim utama diikuti subtimnya
        return Team::with(['members', 'parent'])->withCount('tasks')->orderByRaw('COALESCE(parent_id, id)')->orderByRaw('parent_id IS NOT NULL')
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    #[Computed]
    public function mainTeams()
    {
        return Team::whereNull('parent_id')->orderBy('sort_order')->get();
    }

    #[Computed]
    public function pool()
    {
        return User::active()->withCount('teams')
            ->when($this->poolSearch, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$this->poolSearch}%")->orWhere('username', 'like', "%{$this->poolSearch}%")))
            ->orderByRaw('teams_count > 0')->orderByRaw('COALESCE(name, username)')->get();
    }

    /** Kunci item drag & drop: teamId × 100000 + userId (teamId 0 = daftar pegawai). */
    public const KEY = 100000;

    /**
     * Handler drag & drop. $group = "pool" atau id tim tujuan.
     */
    public function moveMember($item, $position, $group = null): void
    {
        $fromTeam = intdiv((int) $item, self::KEY);
        $from = $fromTeam === 0 ? 'pool' : (string) $fromTeam;
        $userId = (int) $item % self::KEY;
        $user = User::find($userId);
        if (! $user) {
            return;
        }
        $to = (string) $group;

        // Dijatuhkan ke daftar pegawai → keluarkan dari tim asal
        if ($to === 'pool') {
            if ($from !== 'pool') {
                $team = Team::find($from);
                if ($team && ($err = app(\App\Services\TeamService::class)->removalError($team, $user))) {
                    $this->toast($err, 'error');
                    $this->refreshData();

                    return;
                }
                $team?->members()->detach($user->id);
                $this->toast($user->display_name.' dikeluarkan dari '.$team?->name.'.');
            }
            $this->refreshData();

            return;
        }

        $target = Team::findOrFail((int) $to);

        if ($from === (string) $target->id) {
            // Urutkan ulang di tim yang sama
            $ids = $target->members->pluck('id')->reject(fn ($id) => $id == $user->id)->values()->all();
            array_splice($ids, max(0, (int) $position), 0, [$user->id]);
            foreach ($ids as $i => $id) {
                $target->members()->updateExistingPivot($id, ['sort_order' => $i]);
            }
            $this->refreshData();

            return;
        }

        if ($err = app(\App\Services\TeamService::class)->membershipError($target, $user)) {
            $this->toast($err, 'error');
            $this->refreshData();

            return;
        }
        if ($from !== 'pool' && $this->mode === 'move' && ($err = app(\App\Services\TeamService::class)->removalError(Team::find($from), $user))) {
            $this->toast($err, 'error');
            $this->refreshData();

            return;
        }
        if ($from !== 'pool' && $this->mode === 'move') {
            Team::find($from)?->members()->detach($user->id);
        }
        if (! $target->members()->where('users.id', $user->id)->exists()) {
            $target->members()->attach($user->id, ['role' => 'anggota', 'sort_order' => (int) $position]);
        }
        $this->toast($user->display_name.' → '.$target->name);
        $this->refreshData();
    }

    /* ---------------------------------------------------------- Restrukturisasi */

    public function jadikanUtama(int $teamId): void
    {
        $sub = Team::findOrFail($teamId);
        $induk = $sub->parent?->name;
        $this->attempt(fn () => app(\App\Services\TeamService::class)->promoteSub($sub));
        if (! $sub->refresh()->parent_id) {
            $this->refreshData();
            $this->toast($sub->name.' sekarang tim utama (sebelumnya subtim '.$induk.'). Anggota, ketua, dan tugasnya tetap.');
        }
    }

    #[Computed]
    public function mvTasks()
    {
        if (! $this->mvFrom) {
            return collect();
        }

        return \App\Models\Task::with('assignee:id,name,username')->where('team_id', $this->mvFrom)
            ->when($this->mvStatus === 'aktif', fn ($q) => $q->whereIn('status', ['pengajuan', 'todo', 'in_progress', 'revisi', 'review']))
            ->when($this->mvStatus === 'selesai', fn ($q) => $q->whereIn('status', ['selesai', 'batal', 'ditolak']))
            ->when($this->mvSearch, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$this->mvSearch}%")->orWhere('code', 'like', "%{$this->mvSearch}%")
                ->orWhereHas('assignee', fn ($a) => $a->where('name', 'like', "%{$this->mvSearch}%"))))
            ->orderByRaw("CASE WHEN status IN ('selesai','batal','ditolak') THEN 1 ELSE 0 END")->orderByDesc('due_date')->get();
    }

    #[Computed]
    public function mvTargets()
    {
        return Team::where('is_active', true)->where('id', '!=', $this->mvFrom)
            ->orderByRaw('COALESCE(parent_id, id)')->orderByRaw('parent_id IS NOT NULL')->orderBy('sort_order')->get(['id', 'name', 'parent_id']);
    }

    public function bukaPindah(int $teamId): void
    {
        $from = Team::findOrFail($teamId);
        $this->reset(['mvStatus', 'mvSearch', 'mvPilih', 'mvMassal']);
        $this->mvFrom = $from->id;
        unset($this->mvTasks, $this->mvTargets);
        $semua = \App\Models\Task::where('team_id', $from->id)->get(['id', 'assignee_id']);
        $this->mvTujuan = collect(app(\App\Services\TeamService::class)->suggestTargets($from, $semua))
            ->map(fn ($v) => $v ? (string) $v : '')->all();
        if ($semua->isEmpty()) {
            $this->toast($from->name.' tidak punya tugas.', 'info');
            $this->mvFrom = null;
        }
    }

    public function tutupPindah(): void
    {
        $this->reset(['mvFrom', 'mvStatus', 'mvSearch', 'mvPilih', 'mvTujuan', 'mvMassal']);
    }

    public function updatedMvStatus(): void
    {
        unset($this->mvTasks);
    }

    public function updatedMvSearch(): void
    {
        unset($this->mvTasks);
    }

    public function mvPilihSemua(bool $on = true): void
    {
        $tampil = $this->mvTasks->pluck('id')->map(fn ($i) => (string) $i);
        $this->mvPilih = $on ? collect($this->mvPilih)->merge($tampil)->unique()->values()->all()
            : collect($this->mvPilih)->diff($tampil)->values()->all();
    }

    /** Centang semua tugas yang sudah punya saran tujuan. */
    public function mvPilihBersaran(): void
    {
        $this->mvPilih = $this->mvTasks->filter(fn ($t) => ($this->mvTujuan[$t->id] ?? '') !== '')
            ->pluck('id')->map(fn ($i) => (string) $i)->merge($this->mvPilih)->unique()->values()->all();
    }

    /** Terapkan satu tim tujuan untuk semua tugas yang dicentang. */
    public function mvTerapkanMassal(): void
    {
        if (! $this->mvMassal || ! $this->mvPilih) {
            $this->toast('Centang tugas dan pilih tim tujuan dulu.', 'error');

            return;
        }
        foreach ($this->mvPilih as $id) {
            $this->mvTujuan[$id] = $this->mvMassal;
        }
    }

    public function simpanPindah(): void
    {
        $from = Team::findOrFail($this->mvFrom);
        $map = [];
        $tanpa = 0;
        foreach ($this->mvPilih as $id) {
            $to = $this->mvTujuan[$id] ?? '';
            $to === '' ? $tanpa++ : $map[(int) $id] = (int) $to;
        }
        if (! $map) {
            $this->toast($tanpa ? 'Tugas yang dicentang belum punya tim tujuan.' : 'Centang tugas yang akan dipindah.', 'error');

            return;
        }
        $n = app(\App\Services\TeamService::class)->moveTasks($from, $map, auth()->user());
        $sisa = \App\Models\Task::where('team_id', $from->id)->count();
        $this->mvPilih = [];
        unset($this->mvTasks);
        $this->refreshData();
        $this->toast($n.' tugas dipindah dari '.$from->name.'.'.($tanpa ? ' '.$tanpa.' tugas dilewati karena belum ada tim tujuan.' : '')
            .($sisa ? ' Sisa '.$sisa.' tugas.' : ' '.$from->name.' sudah kosong dan bisa dinonaktifkan.'));
        if (! $sisa) {
            $this->tutupPindah();
        }
    }

    /* ---------------------------------------------------------- Ceklis anggota */

    #[Computed]
    public function pilihKandidat()
    {
        return User::pegawai()->with('teams:id,name')
            ->when($this->pilihSearch, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$this->pilihSearch}%")->orWhere('username', 'like', "%{$this->pilihSearch}%")->orWhere('jabatan', 'like', "%{$this->pilihSearch}%")))
            ->orderByRaw('COALESCE(name, username)')->get();
    }

    public function bukaPilih(int $teamId): void
    {
        $team = Team::findOrFail($teamId);
        $this->pilihTeamId = $team->id;
        $this->pilihSearch = '';
        $this->pilih = $team->members()->pluck('users.id')->map(fn ($i) => (string) $i)->all();
    }

    public function tutupPilih(): void
    {
        $this->reset(['pilihTeamId', 'pilih', 'pilihSearch']);
    }

    /** Centang semua pegawai yang sedang tampil (sesuai pencarian). */
    public function pilihSemua(bool $on = true): void
    {
        $tampil = $this->pilihKandidat->pluck('id')->map(fn ($i) => (string) $i);
        $this->pilih = $on
            ? collect($this->pilih)->merge($tampil)->unique()->values()->all()
            : collect($this->pilih)->diff($tampil)->values()->all();
    }

    public function simpanPilih(): void
    {
        $team = Team::with('members')->findOrFail($this->pilihTeamId);
        $svc = app(\App\Services\TeamService::class);
        $now = $team->members->pluck('id')->map(fn ($i) => (int) $i);
        $want = collect($this->pilih)->map(fn ($i) => (int) $i)->unique();
        $masuk = 0;
        $keluar = 0;
        $gagal = [];

        foreach (User::whereIn('id', $want->diff($now))->get() as $u) {
            if ($err = $svc->membershipError($team, $u)) {
                $gagal[] = $err;

                continue;
            }
            $team->members()->attach($u->id, ['role' => 'anggota', 'sort_order' => $now->count() + $masuk]);
            $masuk++;
        }
        foreach (User::whereIn('id', $now->diff($want))->get() as $u) {
            if ($err = $svc->removalError($team, $u)) {
                $gagal[] = $err;

                continue;
            }
            $team->members()->detach($u->id);
            $keluar++;
        }

        $this->tutupPilih();
        $this->refreshData();
        $this->toast($team->name.': '.$masuk.' ditambahkan, '.$keluar.' dikeluarkan.'.($gagal ? ' '.count($gagal).' tidak bisa diubah – '.$gagal[0] : ''), $gagal ? 'error' : 'success');
    }

    public function toggleLeader(int $teamId, int $userId): void
    {
        $team = Team::findOrFail($teamId);
        $member = $team->members()->where('users.id', $userId)->first();
        if (! $member) {
            return;
        }
        $isLeader = $member->pivot->role === 'ketua';
        if (! $isLeader && ($err = app(\App\Services\TeamService::class)->membershipError($team, $member, 'ketua'))) {
            $this->toast($err, 'error');

            return;
        }
        $team->members()->updateExistingPivot($userId, ['role' => $isLeader ? 'anggota' : 'ketua']);
        $this->toast($member->display_name.($isLeader ? ' bukan lagi ketua ' : ' ditetapkan sebagai Ketua ').$team->name.'.');
        $this->refreshData();
    }

    public function removeMember(int $teamId, int $userId): void
    {
        $team = Team::findOrFail($teamId);
        if ($err = app(\App\Services\TeamService::class)->removalError($team, User::findOrFail($userId))) {
            $this->toast($err, 'error');

            return;
        }
        $team->members()->detach($userId);
        $this->refreshData();
    }

    public function shiftTeam(int $teamId, int $dir): void
    {
        $teams = $this->teams->values();
        $idx = $teams->search(fn ($t) => $t->id === $teamId);
        $swap = $idx + $dir;
        if ($idx === false || $swap < 0 || $swap >= $teams->count()) {
            return;
        }
        $ordered = $teams->pluck('id')->all();
        [$ordered[$idx], $ordered[$swap]] = [$ordered[$swap], $ordered[$idx]];
        foreach ($ordered as $i => $id) {
            Team::whereKey($id)->update(['sort_order' => $i + 1]);
        }
        $this->refreshData();
    }

    public function create(): void
    {
        $this->reset('editId', 'name', 'description', 'parent_id');
        $this->color = collect(array_keys(Team::COLORS))->random();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $t = Team::findOrFail($id);
        $this->editId = $t->id;
        $this->name = $t->name;
        $this->color = $t->color;
        $this->description = (string) $t->description;
        $this->parent_id = $t->parent_id;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:100',
            'color' => 'required|in:'.implode(',', array_keys(Team::COLORS)),
            'description' => 'nullable|string|max:500',
            'parent_id' => 'nullable|exists:teams,id',
        ], [], ['name' => 'nama tim', 'parent_id' => 'tim induk']);
        $parent = $this->parent_id ? Team::find($this->parent_id) : null;
        if ($parent && ($parent->parent_id || $parent->id === $this->editId)) {
            $this->addError('parent_id', 'Tim induk harus tim utama.');

            return;
        }
        if ($parent && $this->editId && Team::where('parent_id', $this->editId)->exists()) {
            $this->addError('parent_id', 'Tim ini punya subtim, sehingga tidak bisa dijadikan subtim.');

            return;
        }

        if ($this->editId) {
            Team::findOrFail($this->editId)->update(['name' => $this->name, 'color' => $this->color, 'description' => $this->description, 'parent_id' => $this->parent_id ?: null]);
        } else {
            $slug = Str::slug($this->name);
            if (Team::where('slug', $slug)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            Team::create([
                'name' => $this->name, 'slug' => $slug, 'color' => $this->color, 'description' => $this->description, 'parent_id' => $this->parent_id ?: null,
                'sort_order' => (int) Team::max('sort_order') + 1,
            ]);
        }
        $this->showForm = false;
        $this->toast('Tim disimpan.');
        $this->refreshData();
    }

    public function toggleActive(int $id): void
    {
        $t = Team::findOrFail($id);
        if ($t->is_active) {
            if (Team::where('parent_id', $t->id)->where('is_active', true)->exists()) {
                $this->toast('Jadikan tim utama (atau nonaktifkan) dulu subtim di bawah '.$t->name.'.', 'error');

                return;
            }
            $aktif = \App\Models\Task::where('team_id', $t->id)->whereIn('status', ['pengajuan', 'todo', 'in_progress', 'revisi', 'review'])->count();
            if ($aktif) {
                $this->toast($t->name.' masih punya '.$aktif.' tugas berjalan. Pindahkan dulu lewat “Pindahkan tugas tim”.', 'error');

                return;
            }
        }
        $t->update(['is_active' => ! $t->is_active]);
        $this->refreshData();
    }

    public function delete(): void
    {
        $t = Team::findOrFail($this->confirmDeleteId);
        // Semua tim utama diperlakukan sama: boleh dihapus hanya bila tanpa subtim dan tanpa tugas sama sekali
        if (Team::where('parent_id', $t->id)->exists()) {
            $this->toast('Hapus atau pindahkan dulu subtim di bawah '.$t->name.'.', 'error');
        } elseif (! $t->parent_id && \App\Models\Task::withTrashed()->where('team_id', $t->id)->exists()) {
            $this->toast($t->name.' masih punya tugas. Pindahkan tugasnya dulu, atau cukup nonaktifkan tim ini.', 'error');
        } else {
            if ($t->parent_id) {
                \App\Models\Task::withTrashed()->where('team_id', $t->id)->update(['team_id' => $t->parent_id]);
            }
            $t->delete();
            $this->toast('Tim dihapus.');
        }
        $this->confirmDeleteId = null;
        $this->refreshData();
    }

    private function refreshData(): void
    {
        unset($this->teams, $this->pool, $this->mainTeams);
    }

    public function render()
    {
        return view('livewire.admin.teams');
    }
}
