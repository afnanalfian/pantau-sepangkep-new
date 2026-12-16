<?php

namespace App\Models\Rekrutmen;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Calon petugas (mitra) hasil rekrutmen, diimpor dari Excel. */
class Petugas extends Model
{
    protected $table = 'rekrutmen_petugas';

    protected $guarded = ['id'];

    public const PENAWARAN = [
        'belum' => ['label' => 'Belum ditawarkan', 'chip' => 'bg-navy-50 text-navy-600 ring-line'],
        'sudah' => ['label' => 'Sudah ditawarkan', 'chip' => 'bg-bps-blue-50 text-bps-blue-700 ring-bps-blue/30'],
        'tidak_eligible' => ['label' => 'Tidak eligible', 'chip' => 'bg-rose-50 text-rose-700 ring-rose-600/20'],
    ];

    public const PENGALAMAN = ['SP', 'ST', 'SE', 'Susenas', 'Sakernas', 'SBH'];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'pengalaman' => 'array',
            'direkomendasikan_pada' => 'datetime',
            'penawaran_pada' => 'datetime',
            'terikat_kldi' => 'boolean', 'punya_motor' => 'boolean', 'bisa_motor' => 'boolean', 'capi' => 'boolean',
            'android' => 'boolean', 'bisa_komputer' => 'boolean', 'punya_laptop' => 'boolean', 'pernah_bps' => 'boolean',
            'nik_terverifikasi' => 'boolean', 'jalur_prestasi' => 'boolean',
        ];
    }

    public function direkomendasikanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'direkomendasikan_oleh')->withTrashed();
    }

    public function penawaranOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penawaran_oleh')->withTrashed();
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(Riwayat::class, 'petugas_id')->latest('id');
    }

    public function direkomendasikan(): bool
    {
        return $this->direkomendasikan_pada !== null;
    }

    public function jkLabel(): string
    {
        return ['L' => 'Laki-laki', 'P' => 'Perempuan'][$this->jk] ?? '–';
    }

    /** Nomor untuk tautan WhatsApp: 62xxxxxxxxxx */
    public function waNumber(): ?string
    {
        $d = preg_replace('/\D/', '', (string) $this->telp);
        if ($d === '') {
            return null;
        }
        $d = preg_replace('/^620/', '62', $d);
        $d = preg_replace('/^0/', '62', $d);

        return str_starts_with($d, '62') ? $d : '62'.$d;
    }

    public function telpTampil(): ?string
    {
        $n = $this->waNumber();

        return $n ? '0'.substr($n, 2) : null;
    }
}
