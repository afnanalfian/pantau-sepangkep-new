<?php

namespace App\Livewire\Rekrutmen;

use App\Livewire\Concerns\Toasts;
use App\Livewire\Rekrutmen\Concerns\UbahStatus;
use App\Models\Rekrutmen\Petugas;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Data mikro satu petugas. */
#[Layout('layouts.portal')]
#[Title('Perekrutan Petugas · Detail')]
class Show extends Component
{
    use Toasts;
    use UbahStatus;

    public Petugas $petugas;

    public function render()
    {
        $p = $this->petugas->fresh(['direkomendasikanOleh', 'penawaranOleh', 'riwayat.user']);
        $q = Petugas::where('periode', $p->periode)->orderBy('nama');

        return view('livewire.rekrutmen.show', [
            'p' => $p,
            // Petugas lain di desa yang sama, untuk perbandingan cepat
            'sedesa' => (clone $q)->where('kecamatan', $p->kecamatan)->where('desa', $p->desa)->whereKeyNot($p->id)->get(['id', 'nama', 'direkomendasikan_pada', 'penawaran']),
        ]);
    }
}
