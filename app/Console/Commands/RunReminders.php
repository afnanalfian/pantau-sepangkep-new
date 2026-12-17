<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use App\Notifications\PantauNotification;
use App\Services\TaskService;
use App\Support\Settings;
use App\Support\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Dijalankan scheduler tiap 15 menit:
 *  - Pengingat H-1 deadline
 *  - Notifikasi tugas terlambat (poin dibekukan)
 *  - Verifikasi otomatis: lewat 2x24 jam belum diverifikasi, atau hari deadline berakhir saat menunggu verifikasi
 */
class RunReminders extends Command
{
    protected $signature = 'pantau:reminders';

    protected $description = 'Pengingat deadline, tugas terlambat, dan verifikasi otomatis';

    public function handle(TaskService $tasks): int
    {
        $this->sla($tasks);        // verifikasi otomatis lebih dulu (pengajuan lama ber-output langsung selesai)
        $this->autoReview($tasks);
        $this->deadlines();
        $this->overdue();

        return self::SUCCESS;
    }

    /** Tugas mandiri yang sudah ber-output tapi pengajuannya belum disetujui → menunggu verifikasi. */
    private function autoReview(TaskService $tasks): void
    {
        Task::with('assignee')->where('status', 'pengajuan')->where('type', 'mandiri')
            ->whereHas('attachments', fn ($q) => $q->where('category', 'output'))
            ->each(fn (Task $t) => $tasks->autoReviewSubmission($t, $t->assignee));
    }

    private function deadlines(): void
    {
        $hours = (int) Settings::get('reminder_hours', 24);
        $limit = now()->addHours($hours)->toDateString();

        Task::with('assignee')->whereIn('status', ['todo', 'in_progress', 'revisi'])
            ->where('reminder_sent', false)->whereNotNull('due_date')
            ->whereRaw('COALESCE(extension_until, due_date) <= ?', [$limit])
            ->whereRaw('COALESCE(extension_until, due_date) >= ?', [now()->toDateString()])
            ->each(function (Task $t) {
                app(\App\Services\TaskService::class)->notifyWorkers($t, PantauNotification::forTask('deadline', $t,
                    '⏰ Deadline '.($t->effectiveDueDate()->isToday() ? 'hari ini' : 'besok').': '.$t->title,
                    $t->code.' · jangan lupa unggah output & ajukan selesai.'));
                $t->forceFill(['reminder_sent' => true])->saveQuietly();
                $this->line('Reminder: '.$t->code);
            });
    }

    private function overdue(): void
    {
        Task::with(['assignee', 'creator'])->overdue()->where('overdue_notified', false)
            ->each(function (Task $t) {
                app(\App\Services\TaskService::class)->notifyWorkers($t, PantauNotification::forTask('overdue', $t, 'Tugas melewati deadline – poin dibekukan',
                    $t->title.' · ajukan perpanjangan waktu atau segera selesaikan.'));
                if ($t->creator && ! $t->isWorker($t->creator_id)) {
                    $t->creator->notify(PantauNotification::forTask('overdue', $t, 'Tugas '.$t->assignee?->display_name.' terlambat', $t->title));
                }
                $t->forceFill(['overdue_notified' => true])->saveQuietly();
                $this->line('Overdue: '.$t->code);
            });
    }

    /**
     * Verifikasi otomatis (menggantikan eskalasi ke pimpinan):
     *  - pengajuan / hasil kerja yang tidak diverifikasi dalam 2x24 jam (Pengaturan › sla_hours) → diverifikasi sistem
     *  - hasil kerja yang menunggu verifikasi saat hari deadline-nya berakhir → diverifikasi sistem
     */
    private function sla(TaskService $svc): void
    {
        $hours = (int) Settings::get('sla_hours', 48);
        $batas = now()->subHours($hours);

        Task::with(['verifier', 'assignee', 'collaborators'])->whereIn('status', ['review', 'pengajuan'])
            ->each(function (Task $t) use ($svc, $batas) {
                $sejak = $t->submitted_at ?? $t->created_at;
                $due = $t->effectiveDueDate();
                $lewatWaktu = $sejak && $sejak->lte($batas);
                $lewatDeadline = $t->status === 'review' && $due && $due->copy()->endOfDay()->isPast();
                if (! $lewatWaktu && ! $lewatDeadline) {
                    return;
                }
                $hasil = $svc->autoVerify($t, $lewatWaktu ? 'waktu' : 'deadline');
                if ($hasil) {
                    TaskActivity::create([
                        'task_id' => $t->id, 'action' => 'sla_breach',
                        'description' => 'tidak diverifikasi '.($t->verifier?->display_name ?? '-').' tepat waktu – diverifikasi otomatis',
                        'meta' => ['verifier_id' => $t->verifier_id],
                    ]);
                    $this->line('Auto-verifikasi: '.$t->code.' → '.$hasil);
                }
            });
    }
}
