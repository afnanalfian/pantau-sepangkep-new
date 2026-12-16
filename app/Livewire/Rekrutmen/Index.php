<?php

namespace App\Livewire\Rekrutmen;

use App\Livewire\Concerns\Toasts;
use App\Livewire\Rekrutmen\Concerns\UbahStatus;
use App\Models\Rekrutmen\Petugas;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Data mikro calon petugas: pencarian, filter, rekomendasi & penawaran. */
#[Layout('layouts.portal')]
#[Title('Perekrutan Petugas · Data Petugas')]
class Index extends Component
{
    use Toasts;
    use UbahStatus;
    use WithPagination;

    #[Url(except: '')]
    public string $periode = '';

    #[Url(as: 'q', except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $kecamatan = '';

    #[Url(except: '')]
    public string $desa = '';

    #[Url(except: '')]
    public string $posisi = '';

    #[Url(except: '')]
    public string $jk = '';

    #[Url(except: '')]
    public string $pendidikan = '';

    #[Url(except: '')]
    public string $rekomendasi = ''; // ya | belum

    #[Url(except: '')]
    public string $penawaran = '';

    #[Url(except: '')]
    public string $pengalaman = ''; // pernah | belum | capi | SP | ST | ...

    #[Url(except: '')]
    public string $kldi = ''; // terikat | bebas

    /** @var string[] */
    #[Url(except: [])]
    public array $siap = []; // punya_motor, bisa_motor, android, punya_laptop, bisa_komputer

    #[Url(except: '')]
    public string $umurMin = '';

    #[Url(except: '')]
    public string $umurMax = '';

    #[Url(except: 'nama')]
    public string $urut = 'nama';

    public int $perHal = 25;

    public bool $filterLengkap = false;

    public const SIAP = ['punya_motor' => 'Punya motor', 'bisa_motor' => 'Bisa naik motor', 'android' => 'HP Android', 'punya_laptop' => 'Punya laptop', 'bisa_komputer' => 'Bisa komputer'];

    public function mount(): void
    {
        $this->periode = $this->periode ?: (string) Petugas::latest('id')->value('periode');
        $this->filterLengkap = (bool) ($this->pendidikan || $this->pengalaman || $this->kldi || $this->siap || $this->umurMin || $this->umurMax || $this->jk);
    }

    public function updated(string $p): void
    {
        if ($p === 'kecamatan') {
            $this->desa = '';
        }
        if ($p === 'periode') {
            $this->kecamatan = $this->desa = '';
        }
        $this->resetPage();
    }

    public function resetFilter(): void
    {
        $this->reset(['cari', 'kecamatan', 'desa', 'posisi', 'jk', 'pendidikan', 'rekomendasi', 'penawaran', 'pengalaman', 'kldi', 'siap', 'umurMin', 'umurMax']);
        $this->resetPage();
    }

    protected function sesudahUbah(): void
    {
        unset($this->ringkas);
    }

    #[Computed]
    public function periodes()
    {
        return Petugas::query()->select('periode')->distinct()->orderByDesc('periode')->pluck('periode');
    }

    #[Computed]
    public function opsi(): array
    {
        $base = Petugas::where('periode', $this->periode);

        return [
            'kecamatan' => (clone $base)->whereNotNull('kecamatan')->select('kec_kode', 'kecamatan')->distinct()->orderBy('kec_kode')->get(),
            'desa' => $this->kecamatan ? (clone $base)->where('kecamatan', $this->kecamatan)->whereNotNull('desa')->select('desa_kode', 'desa')->distinct()->orderBy('desa_kode')->get() : collect(),
            'posisi' => (clone $base)->whereNotNull('posisi')->distinct()->orderBy('posisi')->pluck('posisi'),
            'pendidikan' => (clone $base)->whereNotNull('pendidikan')->distinct()->orderBy('pendidikan')->pluck('pendidikan'),
        ];
    }

    public function query(): Builder
    {
        $q = Petugas::query()->where('periode', $this->periode);
        if ($s = trim($this->cari)) {
            $digit = preg_replace('/^(62|0)+/', '', preg_replace('/\D/', '', $s));
            $q->where(function ($w) use ($s, $digit) {
                $w->where('nama', 'like', "%{$s}%")->orWhere('sobat_id', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('alamat', 'like', "%{$s}%")->orWhere('desa', 'like', "%{$s}%");
                if (strlen($digit) >= 4) {
                    $w->orWhereRaw("REPLACE(REPLACE(telp, '-', ''), ' ', '') like ?", ['%'.$digit.'%']);
                }
            });
        }
        foreach (['kecamatan', 'desa', 'posisi', 'jk', 'pendidikan', 'penawaran'] as $f) {
            if ($this->{$f} !== '') {
                $q->where($f, $this->{$f});
            }
        }
        if ($this->rekomendasi) {
            $this->rekomendasi === 'ya' ? $q->whereNotNull('direkomendasikan_pada') : $q->whereNull('direkomendasikan_pada');
        }
        match ($this->pengalaman) {
            '' => null,
            'pernah' => $q->where('pernah_bps', true),
            'belum' => $q->where('pernah_bps', false),
            'capi' => $q->where('capi', true),
            default => in_array($this->pengalaman, Petugas::PENGALAMAN, true) ? $q->where('pengalaman', 'like', '%"'.$this->pengalaman.'"%') : null,
        };
        if ($this->kldi) {
            $q->where('terikat_kldi', $this->kldi === 'terikat');
        }
        foreach (array_intersect($this->siap, array_keys(self::SIAP)) as $f) {
            $q->where($f, true);
        }
        if (is_numeric($this->umurMin)) {
            $q->where('umur', '>=', (int) $this->umurMin);
        }
        if (is_numeric($this->umurMax)) {
            $q->where('umur', '<=', (int) $this->umurMax);
        }

        return $q;
    }

    /** Ringkasan hasil filter */
    #[Computed]
    public function ringkas(): array
    {
        $q = $this->query();

        return [
            'total' => (clone $q)->count(),
            'rekomendasi' => (clone $q)->whereNotNull('direkomendasikan_pada')->count(),
            'sudah' => (clone $q)->where('penawaran', 'sudah')->count(),
            'tidak_eligible' => (clone $q)->where('penawaran', 'tidak_eligible')->count(),
        ];
    }

    public function jumlahFilter(): int
    {
        return count(array_filter([$this->kecamatan, $this->desa, $this->posisi, $this->jk, $this->pendidikan, $this->rekomendasi, $this->penawaran,
            $this->pengalaman, $this->kldi, $this->umurMin, $this->umurMax])) + count($this->siap);
    }

    public function render()
    {
        $q = $this->query()->with('direkomendasikanOleh:id,name,username', 'penawaranOleh:id,name,username');
        match ($this->urut) {
            'kecamatan' => $q->orderBy('kec_kode')->orderBy('desa_kode')->orderBy('nama'),
            'umur' => $q->orderBy('umur')->orderBy('nama'),
            'pengalaman' => $q->orderByDesc('pernah_bps')->orderByDesc('capi')->orderBy('nama'),
            'terbaru' => $q->orderByDesc('direkomendasikan_pada')->orderByDesc('penawaran_pada')->orderBy('nama'),
            default => $q->orderBy('nama'),
        };

        return view('livewire.rekrutmen.index', ['petugas' => $q->paginate(in_array($this->perHal, [25, 50, 100], true) ? $this->perHal : 25)]);
    }
}
