<?php

namespace App\Livewire\Rekrutmen\Concerns;

use App\Models\Rekrutmen\Petugas;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Ubah status rekomendasi & penawaran petugas, dengan catatan siapa & kapan. */
trait UbahStatus
{
    public function rekomendasikan(int $id): void
    {
        $p = Petugas::findOrFail($id);
        if ($p->direkomendasikan()) {
            $this->toast($p->nama.' sudah direkomendasikan oleh '.($p->direkomendasikanOleh?->display_name ?? '–').'.', 'info');

            return;
        }
        DB::transaction(function () use ($p) {
            $p->update(['direkomendasikan_pada' => now(), 'direkomendasikan_oleh' => Auth::id()]);
            $p->riwayat()->create(['user_id' => Auth::id(), 'jenis' => 'rekomendasi', 'dari' => 'belum', 'ke' => 'direkomendasikan', 'created_at' => now()]);
        });
        $this->sesudahUbah();
        $this->toast($p->nama.' direkomendasikan.');
    }

    public function batalRekomendasi(int $id): void
    {
        $p = Petugas::findOrFail($id);
        if (! $p->direkomendasikan()) {
            return;
        }
        abort_unless(Auth::user()->is_admin || $p->direkomendasikan_oleh === Auth::id(), 403, 'Hanya yang merekomendasikan atau admin yang bisa membatalkan.');
        DB::transaction(function () use ($p) {
            $p->update(['direkomendasikan_pada' => null, 'direkomendasikan_oleh' => null]);
            $p->riwayat()->create(['user_id' => Auth::id(), 'jenis' => 'rekomendasi', 'dari' => 'direkomendasikan', 'ke' => 'belum', 'created_at' => now()]);
        });
        $this->sesudahUbah();
        $this->toast('Rekomendasi '.$p->nama.' dibatalkan.');
    }

    public function setPenawaran(int $id, string $status): void
    {
        abort_unless(isset(Petugas::PENAWARAN[$status]), 422);
        $p = Petugas::findOrFail($id);
        if ($p->penawaran === $status) {
            return;
        }
        $dari = $p->penawaran;
        DB::transaction(function () use ($p, $status, $dari) {
            $p->update(['penawaran' => $status, 'penawaran_pada' => now(), 'penawaran_oleh' => Auth::id()]);
            $p->riwayat()->create(['user_id' => Auth::id(), 'jenis' => 'penawaran', 'dari' => $dari, 'ke' => $status, 'created_at' => now()]);
        });
        $this->sesudahUbah();
        $this->toast($p->nama.': '.Petugas::PENAWARAN[$status]['label'].'.');
    }

    protected function sesudahUbah(): void {}
}
