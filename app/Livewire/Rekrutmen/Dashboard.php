<?php

namespace App\Livewire\Rekrutmen;

use App\Livewire\Concerns\Toasts;
use App\Models\Rekrutmen\Petugas;
use App\Services\Rekrutmen\PetugasImporter;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.portal')]
#[Title('Perekrutan Petugas · Dashboard')]
class Dashboard extends Component
{
    use Toasts;
    use WithFileUploads;

    #[Url(except: '')]
    public string $periode = '';

    // ---- Impor (admin) ----
    public bool $imporTampil = false;

    public $file;

    public string $imporPeriode = '';

    public ?array $imporHasil = null;

    public bool $hapusTampil = false;

    public function mount(): void
    {
        $this->periode = $this->periode ?: (string) Petugas::latest('id')->value('periode');
    }

    #[Computed]
    public function periodes()
    {
        return Petugas::query()->select('periode')->distinct()->orderByDesc('periode')->pluck('periode');
    }

    #[Computed]
    public function data(): array
    {
        $all = Petugas::where('periode', $this->periode)->get();
        $n = max(1, $all->count());
        $pct = fn ($c) => round($c / $n * 100);
        $umur = fn ($p) => match (true) { $p->umur === null => 'Tidak diketahui', $p->umur < 25 => '< 25', $p->umur < 35 => '25–34', $p->umur < 45 => '35–44', default => '≥ 45' };

        return [
            'total' => $all->count(),
            'rekomendasi' => $all->whereNotNull('direkomendasikan_pada')->count(),
            'penawaran' => collect(Petugas::PENAWARAN)->map(fn ($v, $k) => $all->where('penawaran', $k)->count()),
            'kecamatan' => $all->groupBy('kecamatan')->map(fn ($g, $k) => [
                'nama' => $k ?: 'Tidak diketahui', 'kode' => $g->first()->kec_kode, 'total' => $g->count(),
                'rekomendasi' => $g->whereNotNull('direkomendasikan_pada')->count(),
                'sudah' => $g->where('penawaran', 'sudah')->count(), 'tidak' => $g->where('penawaran', 'tidak_eligible')->count(),
                'pengalaman' => $g->where('pernah_bps', true)->count(),
            ])->sortBy('kode')->values(),
            'posisi' => $all->countBy(fn ($p) => $p->posisi ?: 'Tidak diketahui')->sortDesc(),
            'pendidikan' => $all->countBy(fn ($p) => $p->pendidikan ?: 'Tidak diketahui')->sortDesc(),
            'jk' => ['Perempuan' => $all->where('jk', 'P')->count(), 'Laki-laki' => $all->where('jk', 'L')->count()],
            'umur' => collect(['< 25', '25–34', '35–44', '≥ 45'])->mapWithKeys(fn ($k) => [$k => $all->filter(fn ($p) => $umur($p) === $k)->count()]),
            'pengalaman' => collect(['Pernah pendataan BPS' => $all->where('pernah_bps', true)->count(), 'Berpengalaman CAPI' => $all->where('capi', true)->count()])
                ->merge(collect(Petugas::PENGALAMAN)->mapWithKeys(fn ($s) => ['Pernah '.$s => $all->filter(fn ($p) => in_array($s, $p->pengalaman ?? [], true))->count()])),
            'kesiapan' => collect(['Punya motor' => 'punya_motor', 'Bisa naik motor' => 'bisa_motor', 'HP Android' => 'android', 'Bisa komputer' => 'bisa_komputer', 'Punya laptop' => 'punya_laptop', 'NIK terverifikasi' => 'nik_terverifikasi'])
                ->map(fn ($f) => ['n' => $all->where($f, true)->count(), 'pct' => $pct($all->where($f, true)->count())]),
            'kldi' => $all->where('terikat_kldi', true)->count(),
            'terakhir' => Petugas::where('periode', $this->periode)->whereNotNull('direkomendasikan_pada')->with('direkomendasikanOleh:id,name,username')
                ->latest('direkomendasikan_pada')->limit(6)->get(),
        ];
    }

    /* ---------------------------------------------------------- Impor */

    public function bukaImpor(): void
    {
        abort_unless(Auth::user()->is_admin, 403);
        $this->reset(['file', 'imporHasil']);
        $this->imporPeriode = $this->periode ?: 'Rekrutmen '.now()->year;
        $this->imporTampil = true;
    }

    public function updatedFile(): void
    {
        $this->imporHasil = null;
        if ($this->file && ! $this->periodes->contains($this->imporPeriode)) {
            // Saran nama periode dari nama file, mis. "Kepka2026.xlsx" → "Kepka 2026"
            $stem = pathinfo($this->file->getClientOriginalName(), PATHINFO_FILENAME);
            $this->imporPeriode = trim(preg_replace('/\s+/', ' ', preg_replace('/(\D)(\d{4})/', '$1 $2', str_replace(['_', '-'], ' ', $stem))));
        }
    }

    public function impor(PetugasImporter $imp, bool $simpan = false): void
    {
        abort_unless(Auth::user()->is_admin, 403);
        $this->validate(['file' => 'required|file|extensions:xlsx,xls|max:20480', 'imporPeriode' => 'required|string|max:60'], [], ['file' => 'file Excel', 'imporPeriode' => 'nama periode']);
        $h = $imp->impor($this->file->getRealPath(), trim($this->imporPeriode), $simpan);
        $this->imporHasil = $h + ['disimpan' => $simpan];
        if ($simpan && $h['total']) {
            $this->periode = trim($this->imporPeriode);
            unset($this->data, $this->periodes);
            $this->toast($h['baru'].' petugas baru, '.$h['diperbarui'].' diperbarui (status rekomendasi & penawaran tetap).');
        }
    }

    public function hapusPeriode(): void
    {
        abort_unless(Auth::user()->is_admin, 403);
        $n = Petugas::where('periode', $this->periode)->delete();
        $this->hapusTampil = false;
        $this->toast('Periode '.$this->periode.' dihapus ('.$n.' petugas).');
        $this->periode = (string) Petugas::latest('id')->value('periode');
        unset($this->data, $this->periodes);
    }

    public function render()
    {
        return view('livewire.rekrutmen.dashboard');
    }
}
