<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Beban kerja bulanan per pegawai (halaman Beban Kerja, terbuka untuk semua pegawai).
 *
 * Tugas yang tampil di bulan M untuk seorang pegawai (pelaksana utama / kolaborator / pelaksana awal yang diambil alih):
 *   - sudah dibuat paling lambat akhir bulan M, dan
 *   - belum selesai saat bulan M dimulai (selesai di bulan M atau sesudahnya, atau belum selesai sama sekali).
 *   Jadi tugas bulan lalu yang masih berjalan / lewat deadline dan belum dikerjakan ikut ke bulan M,
 *   sedangkan tugas yang sudah selesai di bulan sebelumnya (tepat waktu atau terlambat) tidak.
 *
 * Kategori (dilihat per akhir bulan M; bulan berjalan per hari ini):
 *   selesai   – selesai tepat waktu                          (hijau)
 *   berjalan  – belum selesai, deadline belum lewat          (biru)
 *   terlambat – deadline lewat, baik belum maupun sudah selesai (merah).
 *               Patokan: waktu hasil terakhir dikumpulkan, bukan waktu diverifikasi; deadline = perpanjangan/deadline revisi bila ada.
 */
class BebanKerjaService
{
    public const KATEGORI = [
        'selesai' => ['label' => 'Selesai', 'bar' => 'bg-bps-green', 'soft' => 'bg-bps-green-50 text-bps-green-700'],
        'berjalan' => ['label' => 'Sedang berjalan', 'bar' => 'bg-bps-blue', 'soft' => 'bg-bps-blue-50 text-bps-blue-700'],
        'terlambat' => ['label' => 'Lewat deadline', 'bar' => 'bg-rose-500', 'soft' => 'bg-rose-50 text-rose-700'],
    ];

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, array{user: User, items: Collection, selesai: int, berjalan: int, terlambat: int, total: int}>
     */
    public function bulan(Collection $users, Carbon $month): Collection
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $isPast = $end->lt(now());
        $asOf = $isPast ? $end : now();
        // Belum selesai & deadline < batas → lewat deadline. Bulan lalu: deadline di hari terakhir bulan pun sudah lewat.
        $batas = $isPast ? $end->copy()->addDay()->toDateString() : now()->toDateString();

        $ids = $users->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (! $ids) {
            return collect();
        }
        $idSet = array_flip($ids);

        $collab = DB::table('task_collaborators')->where('status', 'aktif')->whereIn('user_id', $ids)->get(['task_id', 'user_id']);
        $collabByTask = $collab->groupBy('task_id')->map(fn ($g) => $g->pluck('user_id')->map(fn ($i) => (int) $i)->all());

        $tasks = Task::query()
            ->whereNotIn('status', ['batal', 'ditolak', 'pengajuan'])
            ->where(fn ($q) => $q->whereIn('assignee_id', $ids)->orWhereIn('taken_over_from', $ids)->orWhereIn('id', $collab->pluck('task_id')->unique()))
            ->where('created_at', '<=', $end)
            ->where(fn ($q) => $q->where('status', '!=', 'selesai')->orWhere('completed_at', '>=', $start))
            ->get(['id', 'code', 'title', 'assignee_id', 'taken_over_from', 'status', 'due_date', 'extension_until', 'submitted_at', 'completed_at', 'created_at']);

        $per = [];
        foreach ($tasks as $t) {
            $due = ($t->extension_until ?? $t->due_date)?->toDateString();
            $done = $t->status === 'selesai' && $t->completed_at && $t->completed_at->lte($asOf);
            // Tepat waktu dinilai dari saat hasil terakhir dikumpulkan (bukan saat diverifikasi),
            // jadi menunggu verifikasi tidak membuat tugas terlambat. Revisi dengan deadline tambahan memperpanjang deadline.
            $kumpul = $t->submitted_at && $t->submitted_at->lte($asOf) && in_array($t->status, ['review', 'selesai'], true) ? $t->submitted_at : null;
            if ($done) {
                $late = $due && ($kumpul ?? $t->completed_at)->toDateString() > $due;
            } else {
                $late = $due && $due < $batas && ! ($kumpul && $kumpul->toDateString() <= $due);
            }
            $kat = $late ? 'terlambat' : ($done ? 'selesai' : 'berjalan');

            $workers = [];
            foreach (array_merge([(int) $t->assignee_id], $collabByTask[$t->id] ?? []) as $w) {
                if (isset($idSet[$w])) {
                    $workers[$w] = $kat;
                }
            }
            // Pelaksana awal tugas yang diambil alih ketua: tercatat lewat deadline
            if ($t->taken_over_from && isset($idSet[(int) $t->taken_over_from]) && ! isset($workers[(int) $t->taken_over_from])) {
                $workers[(int) $t->taken_over_from] = 'terlambat';
            }
            foreach ($workers as $uid => $k) {
                $per[$uid][] = ['task' => $t, 'kat' => $k, 'due' => $due, 'done' => $done, 'alih' => (int) $t->taken_over_from === $uid];
            }
        }

        $urut = ['selesai' => 0, 'berjalan' => 1, 'terlambat' => 2];

        return $users->map(function (User $u) use ($per, $urut) {
            $items = collect($per[$u->id] ?? [])->sortBy(fn ($i) => [$urut[$i['kat']], $i['due'] ?? '9999'])->values();
            $c = $items->countBy('kat');

            return [
                'user' => $u,
                'items' => $items,
                'selesai' => $c['selesai'] ?? 0,
                'berjalan' => $c['berjalan'] ?? 0,
                'terlambat' => $c['terlambat'] ?? 0,
                'total' => $items->count(),
            ];
        })->values();
    }
}
