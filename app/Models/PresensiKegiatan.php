<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PresensiKegiatan extends Model
{
    protected $fillable = ['jenis', 'nama', 'tanggal', 'jam', 'tempat', 'keterangan', 'created_by'];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public const JENIS = [
        'apel' => ['label' => 'Apel', 'class' => 'bg-bps-orange-50 text-bps-orange-700 ring-bps-orange/30', 'dot' => 'bg-bps-orange'],
        'rapat' => ['label' => 'Rapat', 'class' => 'bg-bps-blue-50 text-bps-blue-700 ring-bps-blue/30', 'dot' => 'bg-bps-blue'],
    ];

    public const STATUS = [
        'hadir' => 'Hadir',
        'izin' => 'Izin / DL / Cuti',
        'absen' => 'Tidak hadir',
    ];

    public function kehadirans(): HasMany
    {
        return $this->hasMany(PresensiKehadiran::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Waktu ringkas: "Kamis, 3 Des 2026 · 07.30 · Halaman kantor" */
    public function waktuTempat(): string
    {
        return tgl($this->tanggal, 'l, j M Y').($this->jam ? ' · '.str_replace(':', '.', substr($this->jam, 0, 5)) : '').($this->tempat ? ' · '.$this->tempat : '');
    }

    /** Kirim notifikasi agenda (apel/rapat) ke seluruh pegawai aktif, kecuali pelaku. Dikirim setelah respons agar halaman tidak menunggu. */
    public function beritahuSemua(string $judul, ?int $kecualiId = null): void
    {
        $notif = new \App\Notifications\PantauNotification('agenda', $judul, $this->nama.' · '.$this->waktuTempat(),
            route('calendar', ['month' => $this->tanggal->format('Y-m'), 'agenda' => $this->id]), null, $kecualiId);
        dispatch(function () use ($notif, $kecualiId) {
            $users = User::pegawai()->when($kecualiId, fn ($q) => $q->whereKeyNot($kecualiId))->get();
            \Illuminate\Support\Facades\Notification::send($users, $notif);
        })->afterResponse();
    }

    public function jenisLabel(): string
    {
        return self::JENIS[$this->jenis]['label'] ?? $this->jenis;
    }
}
