<?php

namespace App\Livewire\Tasks;

use App\Livewire\Concerns\Toasts;
use App\Models\Task;
use App\Services\TaskService;
use App\Support\Settings;
use App\Support\WorkingDays;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Persetujuan & Verifikasi')]
class Approvals extends Component
{
    use Toasts;

    #[Url]
    public string $tab = 'review'; // review | pengajuan | perpanjangan | semua

    public ?int $noteFor = null;

    public string $noteType = '';

    public string $note = '';

    protected function base()
    {
        $u = Auth::user();
        $q = Task::with(['assignee', 'team', 'verifier'])->withCount('attachments');
        if (! ($this->tab === 'semua' && $u->is_pimpinan)) {
            $q->where('verifier_id', $u->id);
        }

        return $q;
    }

    #[Computed]
    public function counts(): array
    {
        $u = Auth::user();

        return [
            'review' => Task::where('verifier_id', $u->id)->where('status', 'review')->count(),
            'pengajuan' => Task::where('verifier_id', $u->id)->where('status', 'pengajuan')->count(),
            'perpanjangan' => $this->extensionQuery()->count(),
            'delegasi' => $this->delegationQuery()->count(),
            'kolaborator' => $this->collabQuery()->count(),
            'terlambat' => $this->stalledQuery()->count(),
        ];
    }

    /** Tugas belum dikerjakan padahal deadline lewat, yang bisa saya ambil alih. */
    protected function stalledQuery()
    {
        $u = Auth::user();
        $q = Task::with(['assignee', 'team', 'collaborators'])->where('status', 'todo')->whereNotNull('due_date')
            ->whereRaw('COALESCE(extension_until, due_date) < ?', [today()->toDateString()])
            ->where('assignee_id', '!=', $u->id);
        if (! $u->is_pimpinan && ! $u->is_admin) {
            $q->where(fn ($w) => $w->where('creator_id', $u->id)->orWhereIn('team_id', $u->supervisedTeamIds()));
        }

        return $q->orderByRaw('COALESCE(extension_until, due_date)');
    }

    public function takeOver(int $id): void
    {
        $t = Task::findOrFail($id);
        $this->attempt(function () use ($t) {
            $to = app(TaskService::class)->takeOver($t, Auth::user());
            $this->toast('Tugas diambil alih. Kini dikerjakan '.($to->id === Auth::id() ? 'Anda' : $to->display_name).'.');
        });
        unset($this->items, $this->counts);
    }

    /** Permintaan alih tugas yang ditujukan ke saya. */
    protected function delegationQuery()
    {
        return \App\Models\TaskDelegation::with(['task.creator', 'from'])->where('to_user_id', Auth::id())->where('status', 'menunggu')
            ->whereHas('task', fn ($q) => $q->whereIn('status', ['todo', 'in_progress', 'revisi']))->oldest();
    }

    /** Usulan kolaborator pada tugas yang saya kelola (pemberi tugas / verifikator / ketua). */
    protected function collabQuery()
    {
        $u = Auth::user();

        return \Illuminate\Support\Facades\DB::table('task_collaborators')->where('task_collaborators.status', 'diajukan')
            ->join('tasks', 'tasks.id', '=', 'task_collaborators.task_id')->whereNull('tasks.deleted_at')
            ->whereNotIn('tasks.status', ['selesai', 'batal', 'ditolak'])
            ->where(function ($w) use ($u) {
                $w->where('tasks.creator_id', $u->id)->orWhere('tasks.verifier_id', $u->id);
                if ($u->is_pimpinan || $u->is_admin) {
                    $w->orWhereRaw('1=1');
                } elseif ($u->supervisedTeamIds()->isNotEmpty()) {
                    $w->orWhereIn('tasks.team_id', $u->supervisedTeamIds());
                }
            })
            ->select('task_collaborators.*');
    }

    protected function extensionQuery()
    {
        $u = Auth::user();

        return Task::with(['assignee'])->where('extension_reason', 'like', '[DIAJUKAN]%')
            ->where(fn ($w) => $w->where('creator_id', $u->id)->orWhere('verifier_id', $u->id)
                ->when($u->is_pimpinan, fn ($x) => $x->orWhereRaw('1=1')));
    }

    #[Computed]
    public function items()
    {
        return match ($this->tab) {
            'pengajuan' => $this->base()->where('status', 'pengajuan')->oldest('submitted_at')->get(),
            'perpanjangan' => $this->extensionQuery()->get(),
            'delegasi' => $this->delegationQuery()->get(),
            'terlambat' => $this->stalledQuery()->get(),
            'kolaborator' => $this->collabQuery()->get()->map(fn ($r) => (object) ['row' => $r, 'task' => Task::with('assignee')->find($r->task_id), 'user' => \App\Models\User::find($r->user_id), 'by' => \App\Models\User::find($r->added_by)]),
            'semua' => $this->base()->whereIn('status', ['review', 'pengajuan'])->oldest('submitted_at')->get(),
            default => $this->base()->where('status', 'review')->oldest('submitted_at')->get(),
        };
    }

    public function slaDeadline(Task $t)
    {
        $sejak = $t->submitted_at ?? $t->created_at;
        if (! $sejak) {
            return null;
        }
        $batas = $sejak->copy()->addHours((int) Settings::get('sla_hours', 48));
        // Hasil kerja yang menunggu verifikasi juga diverifikasi otomatis saat hari deadline berakhir
        $due = $t->status === 'review' ? $t->effectiveDueDate()?->copy()->endOfDay() : null;

        return $due && $due->lt($batas) ? $due : $batas;
    }

    public function approve(int $id): void
    {
        $t = Task::findOrFail($id);
        $svc = app(TaskService::class);
        $t->status === 'pengajuan'
            ? $this->attempt(fn () => $svc->approveSubmission($t, Auth::user()), 'Pengajuan disetujui.')
            : $this->attempt(fn () => $svc->approve($t, Auth::user()), 'Tugas diverifikasi selesai. Poin tercatat.');
        unset($this->items, $this->counts);
    }

    public ?string $revisionDeadline = null;

    public function openNote(int $id, string $type): void
    {
        $this->noteFor = $id;
        $this->noteType = $type;
        $this->note = '';
        $this->revisionDeadline = \App\Livewire\Tasks\Show::saranDeadlineRevisi(Task::findOrFail($id))->toDateString();
        $this->resetValidation();
    }

    public function submitNote(): void
    {
        $this->validate(['note' => 'required|string|max:3000'], [], ['note' => 'catatan']);
        $t = Task::findOrFail($this->noteFor);
        $svc = app(TaskService::class);
        $ok = $this->noteType === 'reject'
            ? $this->attempt(fn () => $svc->reject($t, Auth::user(), $this->note), 'Pengajuan ditolak.')
            : $this->attempt(fn () => $svc->requestRevision($t, Auth::user(), $this->note, $this->revisionDeadline), 'Revisi diminta.');
        if ($ok) {
            $this->noteFor = null;
        }
        unset($this->items, $this->counts);
    }

    public function decideDelegation(int $id, bool $accept): void
    {
        $d = \App\Models\TaskDelegation::findOrFail($id);
        $svc = app(TaskService::class);
        $accept
            ? $this->attempt(fn () => $svc->acceptDelegation($d, Auth::user()), 'Tugas diterima dan kini menjadi tanggung jawab Anda.')
            : $this->attempt(fn () => $svc->rejectDelegation($d, Auth::user()), 'Permintaan alih tugas ditolak.');
        unset($this->items, $this->counts);
    }

    public function decideCollaborator(int $taskId, int $userId, bool $approve): void
    {
        $this->attempt(fn () => app(TaskService::class)->decideCollaborator(Task::findOrFail($taskId), Auth::user(), $userId, $approve),
            $approve ? 'Kolaborator disetujui.' : 'Usulan kolaborator ditolak.');
        unset($this->items, $this->counts);
    }

    public function decideExtension(int $id, bool $approve): void
    {
        app(TaskService::class)->decideExtension(Task::findOrFail($id), Auth::user(), $approve);
        $this->toast($approve ? 'Perpanjangan disetujui.' : 'Perpanjangan ditolak.');
        unset($this->items, $this->counts);
    }

    public function render()
    {
        return view('livewire.tasks.approvals');
    }
}
