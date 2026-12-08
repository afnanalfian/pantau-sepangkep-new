<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aturan tim & subtim:
 *  - Subtim bernaung di bawah satu tim utama (satu tingkat saja).
 *  - Ketua subtim wajib anggota tim utamanya.
 *  - Ketua tim utama boleh menjadi ketua/anggota subtimnya sendiri
 *    (dan tetap bisa memberi tugas ke subtim & mengintervensi tugasnya).
 *  - Anggota subtim bebas: dari tim utama maupun dari luar tim utama.
 */
class TeamService
{
    /** Pesan kesalahan bila user tidak boleh masuk tim ini dengan peran tsb, null bila boleh. */
    public function membershipError(Team $team, User $user, string $role = 'anggota'): ?string
    {
        if ($team->parent_id) {
            $parent = $team->parent;
            if ($role === 'ketua' && $parent && ! $parent->members()->where('users.id', $user->id)->exists()) {
                return 'Ketua subtim harus anggota '.$parent->name.'.';
            }
        }

        return null;
    }

    /** Validasi sebelum mengeluarkan anggota tim utama yang menjadi ketua subtim. */
    public function removalError(Team $team, User $user): ?string
    {
        if (! $team->parent_id) {
            $sub = Team::where('parent_id', $team->id)->whereHas('leaders', fn ($q) => $q->where('users.id', $user->id))->value('name');
            if ($sub) {
                return $user->display_name.' adalah ketua subtim '.$sub.'. Ganti dulu ketua subtim tersebut.';
            }
        }

        return null;
    }

    public function canManageSubs(User $actor, Team $parent): bool
    {
        return ! $parent->parent_id && ($actor->is_admin || $actor->ledMainTeamIds()->contains($parent->id));
    }

    /**
     * Simpan (buat / ubah) subtim beserta ketua dan anggotanya.
     *
     * @param  array{name:string,color?:string,description?:string,leader_id:int,member_ids:array}  $data
     */
    public function saveSub(Team $parent, array $data, User $actor, ?Team $sub = null): Team
    {
        if (! $this->canManageSubs($actor, $parent)) {
            abort(403, 'Hanya ketua '.$parent->name.' atau admin yang dapat mengelola subtimnya.');
        }
        if ($sub && $sub->parent_id !== $parent->id) {
            abort(404);
        }
        $leader = User::active()->find($data['leader_id'] ?? 0);
        if (! $leader) {
            throw ValidationException::withMessages(['subLeader' => 'Pilih ketua subtim.']);
        }
        if (! $parent->members()->where('users.id', $leader->id)->exists()) {
            throw ValidationException::withMessages(['subLeader' => 'Ketua subtim harus anggota atau ketua '.$parent->name.'.']);
        }
        $memberIds = collect($data['member_ids'] ?? [])->map(fn ($i) => (int) $i)->reject(fn ($i) => $i === $leader->id)->unique();

        return DB::transaction(function () use ($parent, $data, $sub, $leader, $memberIds) {
            $attrs = [
                'name' => trim($data['name']),
                'color' => $data['color'] ?? $parent->color,
                'description' => $data['description'] ?? null,
                'parent_id' => $parent->id,
            ];
            if ($sub) {
                $sub->update($attrs);
            } else {
                $slug = Str::slug($parent->name.' '.$attrs['name']);
                if (Team::where('slug', $slug)->exists()) {
                    $slug .= '-'.Str::lower(Str::random(4));
                }
                $sub = Team::create($attrs + ['slug' => $slug, 'is_core' => false, 'is_active' => true,
                    'sort_order' => (int) Team::where('parent_id', $parent->id)->max('sort_order') + 1]);
            }
            $sync = [$leader->id => ['role' => 'ketua', 'sort_order' => 0]];
            $i = 1;
            foreach ($memberIds as $id) {
                $sync[$id] = ['role' => 'anggota', 'sort_order' => $i++];
            }
            $sub->members()->sync($sync);

            return $sub;
        });
    }

    public function deleteSub(Team $sub, User $actor): void
    {
        if (! $sub->parent_id || ! $this->canManageSubs($actor, $sub->parent)) {
            abort(403);
        }
        DB::transaction(function () use ($sub) {
            // Tugas subtim dipindahkan ke tim utamanya agar tetap tercatat
            \App\Models\Task::withTrashed()->where('team_id', $sub->id)->update(['team_id' => $sub->parent_id]);
            $sub->members()->detach();
            $sub->delete();
        });
    }

    /* ------------------------------------------------ Restrukturisasi tim */

    /** Subtim dijadikan tim utama: anggota, ketua, dan tugasnya tetap. */
    public function promoteSub(Team $sub): Team
    {
        if (! $sub->parent_id) {
            throw ValidationException::withMessages(['team' => $sub->name.' sudah tim utama.']);
        }
        $parent = $sub->parent;
        DB::transaction(function () use ($sub, $parent) {
            // Taruh setelah tim induk lamanya (dan pecahan lain yang sudah lebih dulu dijadikan tim utama)
            $pos = (int) (Team::whereNull('parent_id')->where('asal_id', $parent->id)->max('sort_order') ?? $parent->sort_order);
            Team::whereNull('parent_id')->where('sort_order', '>', $pos)->increment('sort_order');
            $sub->forceFill(['parent_id' => null, 'asal_id' => $parent->id, 'sort_order' => $pos + 1])->save();
        });

        return $sub->refresh();
    }

    /**
     * Saran tim tujuan untuk tugas yang dipindah dari $from:
     * 1) pecahan $from (bekas subtimnya) tempat pelaksana menjadi anggota, bila tepat satu;
     * 2) selain itu tim aktif lain tempat pelaksana menjadi anggota, bila tepat satu.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Task>  $tasks
     * @return array<int, int|null> taskId => teamId
     */
    public function suggestTargets(Team $from, $tasks): array
    {
        $userIds = $tasks->pluck('assignee_id')->filter()->unique();
        $teamsOf = DB::table('team_user')->join('teams', 'teams.id', '=', 'team_user.team_id')
            ->where('teams.is_active', true)->where('teams.id', '!=', $from->id)
            ->whereIn('team_user.user_id', $userIds)->get(['team_user.user_id', 'team_user.role', 'teams.id', 'teams.parent_id', 'teams.asal_id'])
            ->groupBy('user_id');

        $out = [];
        foreach ($tasks as $t) {
            $opts = collect($teamsOf[$t->assignee_id] ?? []);
            $pecahan = $opts->where('asal_id', $from->id);
            if ($pecahan->count() === 1) {
                $out[$t->id] = $pecahan->first()->id;

                continue;
            }
            if ($pecahan->count() > 1) {
                // Anggota beberapa pecahan: pilih yang ia ketuai, bila tepat satu
                $ketua = $pecahan->where('role', 'ketua');
                $out[$t->id] = $ketua->count() === 1 ? $ketua->first()->id : null;

                continue;
            }
            // Utamakan tim utama; subtim hanya bila tidak ada tim utama lain
            $main = $opts->whereNull('parent_id');
            $pick = $main->count() === 1 ? $main->first() : ($main->isEmpty() && $opts->count() === 1 ? $opts->first() : null);
            $out[$t->id] = $pick?->id;
        }

        return $out;
    }

    /**
     * Pindahkan tugas ke tim lain. Tugas tidak dihapus; riwayat dicatat dan verifikator tugas aktif disesuaikan.
     *
     * @param  array<int|string, int|string>  $map  taskId => teamId tujuan
     * @return int jumlah tugas dipindah
     */
    public function moveTasks(Team $from, array $map, User $actor): int
    {
        $targets = Team::whereIn('id', array_unique(array_map('intval', $map)))->get()->keyBy('id');
        $svc = app(TaskService::class);
        $n = 0;

        DB::transaction(function () use ($from, $map, $actor, $targets, $svc, &$n) {
            $tasks = \App\Models\Task::with('assignee')->where('team_id', $from->id)->whereIn('id', array_keys($map))->get();
            foreach ($tasks as $t) {
                $to = $targets[(int) $map[$t->id]] ?? null;
                if (! $to || $to->id === $from->id) {
                    continue;
                }
                $t->team_id = $to->id;
                $t->setRelation('team', $to);
                if ($t->assignee && in_array($t->status, ['pengajuan', 'todo', 'in_progress', 'revisi', 'review'], true)) {
                    $v = $svc->resolveVerifier($t);
                    if ($v) {
                        $t->verifier_id = $v;
                    }
                }
                $t->saveQuietly();
                $svc->log($t, $actor, 'team_moved', 'Tim dipindah dari '.$from->name.' ke '.$to->name.'.', ['from' => $from->id, 'to' => $to->id]);
                $n++;
            }
        });

        return $n;
    }
}
