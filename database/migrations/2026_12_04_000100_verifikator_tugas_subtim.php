<?php

use App\Models\Task;
use App\Services\TaskService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Tugas aktif di subtim: verifikator dipindah ke ketua subtim (aturan baru). */
    public function up(): void
    {
        $svc = app(TaskService::class);
        Task::with('assignee')
            ->whereIn('status', ['todo', 'in_progress', 'revisi', 'review'])->where('type', '!=', 'mandiri')
            ->whereIn('team_id', fn ($q) => $q->select('id')->from('teams')->whereNotNull('parent_id'))
            ->chunkById(200, function ($tasks) use ($svc) {
                foreach ($tasks as $t) {
                    if (! $t->assignee) {
                        continue;
                    }
                    $baru = $svc->resolveVerifier($t);
                    if ($baru && $baru !== $t->verifier_id) {
                        $t->forceFill(['verifier_id' => $baru])->saveQuietly();
                    }
                }
            });
    }

    public function down(): void {}
};
