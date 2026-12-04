<?php

namespace App\Livewire\Monitoring;

use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\BebanKerjaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Beban Kerja Pegawai')]
class Workload extends Component
{
    #[Url]
    public string $month = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $team = '';

    #[Url(except: 'total')]
    public string $sort = 'total'; // total | terlambat | selesai | nama

    /** Pegawai yang rincian tugasnya sedang dibuka (klik batang) */
    #[Url(as: 'p', except: null)]
    public ?int $pegawai = null;

    public function mount(): void
    {
        $this->month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->format('Y-m');
    }

    public function shift(int $n): void
    {
        $this->month = Carbon::parse($this->month.'-01')->addMonths($n)->format('Y-m');
    }

    #[On('tasks-changed')]
    public function refresh(): void
    {
        unset($this->rows);
    }

    #[Computed]
    public function teams()
    {
        return Team::where('is_active', true)->orderByRaw('COALESCE(parent_id, id), parent_id IS NOT NULL, sort_order')->get(['id', 'name', 'parent_id']);
    }

    #[Computed]
    public function rows()
    {
        $q = User::pegawai()->orderByRaw('COALESCE(name, username)');
        if ($this->team) {
            $q->whereHas('teams', fn ($w) => $w->where('teams.id', $this->team));
        }
        if ($s = trim($this->search)) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('username', 'like', "%{$s}%")
                ->orWhere('jabatan', 'like', "%{$s}%")->orWhere('nip', 'like', "%{$s}%"));
        }
        $rows = app(BebanKerjaService::class)->bulan($q->get(), Carbon::parse($this->month.'-01'));

        $sorted = match ($this->sort) {
            'terlambat' => $rows->sortByDesc(fn ($r) => [$r['terlambat'], $r['total']]),
            'selesai' => $rows->sortByDesc(fn ($r) => [$r['selesai'], $r['total']]),
            'nama' => $rows,
            default => $rows->sortByDesc(fn ($r) => [$r['total'], $r['terlambat']]),
        };

        return $sorted->values();
    }

    public function render()
    {
        $rows = $this->rows;
        $ids = $rows->flatMap(fn ($r) => $r['items']->pluck('task.id'))->unique();
        $me = Auth::user();
        $max = max(1, (int) $rows->max('total'));
        // Skala sumbu X yang "rapi": langkah 1/2/5/10/… dengan ±4–6 garis bantu
        $step = collect([1, 2, 5, 10, 20, 25, 50, 100])->first(fn ($s) => $max / $s <= 6) ?? 100;
        $skala = (int) (ceil($max / $step) * $step);

        return view('livewire.monitoring.workload', [
            'monthLabel' => bulan_tahun(Carbon::parse($this->month.'-01')),
            'isCurrent' => $this->month === now()->format('Y-m'),
            'skala' => $skala,
            'ticks' => range(0, $skala, $step),
            'detail' => $this->pegawai ? $rows->first(fn ($r) => $r['user']->id === $this->pegawai) : null,
            'sum' => ['selesai' => $rows->sum('selesai'), 'berjalan' => $rows->sum('berjalan'), 'terlambat' => $rows->sum('terlambat')],
            // Judul tugas bisa diklik hanya bila pengguna memang berhak membuka tugasnya
            'bisaBuka' => $ids->isEmpty() ? [] : array_flip(Task::visibleTo($me)->whereIn('tasks.id', $ids)->pluck('tasks.id')->all()),
            'kat' => BebanKerjaService::KATEGORI,
        ]);
    }
}
