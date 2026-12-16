<?php

namespace App\Services\Rekrutmen;

use App\Models\Rekrutmen\Petugas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Impor hasil rekrutmen petugas (ekspor Excel dari aplikasi rekrutmen mitra BPS).
 * Kolom dikenali dari judulnya. Baris yang sudah ada (Sobat ID / email sama dalam periode yang sama)
 * diperbarui datanya, sedangkan status rekomendasi & penawaran tetap.
 */
class PetugasImporter
{
    private const KOLOM = [
        'nama' => ['namalengkap', 'nama'],
        'posisi' => ['posisi'],
        'status_seleksi' => ['statusseleksi'],
        'alamat' => ['alamatdetail', 'alamat'],
        'kecamatan' => ['alamatkecamatan', 'kecamatan'],
        'desa' => ['alamatdesakel', 'desakelurahan', 'desa'],
        'ttl' => ['tempattanggallahir', 'ttl'],
        'umur' => ['umur'],
        'jk' => ['jeniskelamin', 'jk'],
        'status_kawin' => ['statuskawin'],
        'pendidikan' => ['pendidikan'],
        'pekerjaan' => ['pekerjaan'],
        'pekerjaan_lain' => ['deskripsipekerjaanlain'],
        'terikat_kldi' => ['terikatkontrakkldilain'],
        'nama_kldi' => ['namakldi'],
        'ket_kldi' => ['keterangankldi'],
        'telp' => ['notelp', 'nohp', 'telepon'],
        'sobat_id' => ['sobatid'],
        'email' => ['email'],
        'punya_motor' => ['punyakendaraanbermotor'],
        'bisa_motor' => ['bisamengendaraimotor'],
        'capi' => ['berpengalamancapi'],
        'android' => ['punyahpandroid'],
        'merk_hp' => ['merkhp'],
        'tipe_hp' => ['tipehp'],
        'ram_hp' => ['ramhp'],
        'bisa_komputer' => ['bisakomputer'],
        'punya_laptop' => ['punyalaptop'],
        'pernah_bps' => ['pernahpendataanbps'],
        'p_SP' => ['pernahsp'], 'p_ST' => ['pernahst'], 'p_SE' => ['pernahse'],
        'p_Susenas' => ['pernahsusenas'], 'p_Sakernas' => ['pernahsakernas'], 'p_SBH' => ['pernahsbh'],
        'status_nik' => ['statusnik'],
        'jalur_prestasi' => ['jalurprestasi'],
        'nama_pj' => ['namapj'],
    ];

    private const BULAN = ['januari' => 1, 'februari' => 2, 'pebruari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7,
        'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'nopember' => 11, 'desember' => 12];

    /** @return array{baris: array<int, array>, masalah: string[]} */
    public function baca(string $path): array
    {
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
        $norm = fn ($v) => preg_replace('/[^a-z]/', '', strtolower((string) $v));
        $kol = [];
        $mulai = null;
        foreach (array_slice($rows, 0, 10, true) as $i => $r) {
            $kol = [];
            foreach ($r as $idx => $judul) {
                foreach (self::KOLOM as $f => $alias) {
                    if (! isset($kol[$f]) && in_array($norm($judul), $alias, true)) {
                        $kol[$f] = $idx;
                    }
                }
            }
            if (isset($kol['nama'], $kol['posisi'])) {
                $mulai = $i + 1;
                break;
            }
        }
        if ($mulai === null) {
            return ['baris' => [], 'masalah' => ['Kolom "Nama Lengkap" dan "Posisi" tidak ditemukan di 10 baris pertama.']];
        }

        $baris = [];
        $masalah = [];
        foreach (array_slice($rows, $mulai, null, true) as $i => $r) {
            $g = fn ($f) => isset($kol[$f]) ? (is_string($v = $r[$kol[$f]] ?? null) ? trim($v) : $v) : null;
            $nama = (string) $g('nama');
            // Baris catatan di bawah tabel ("*Keterangan", "Umur dihitung ...") tidak punya posisi/kontak
            if ($nama === '' || (! $g('posisi') && ! $g('email') && ! $g('telp'))) {
                continue;
            }
            [$kecKode, $kec] = $this->kode($g('kecamatan'));
            [$desaKode, $desa] = $this->kode($g('desa'));
            [$tempat, $tgl] = $this->ttl((string) $g('ttl'));
            $pengalaman = array_values(array_filter(Petugas::PENGALAMAN, fn ($p) => $this->ya($g('p_'.$p))));
            $baris[] = [
                'nama' => mb_substr(preg_replace('/\s+/', ' ', $nama), 0, 255),
                'posisi' => $this->teks($g('posisi'), 100),
                'status_seleksi' => $this->teks($g('status_seleksi'), 60),
                'alamat' => $this->teks($g('alamat'), 255),
                'kec_kode' => $kecKode, 'kecamatan' => $kec,
                'desa_kode' => $desaKode, 'desa' => $desa,
                'tempat_lahir' => $tempat, 'tanggal_lahir' => $tgl,
                'umur' => is_numeric($g('umur')) ? (int) round((float) $g('umur')) : null,
                'jk' => match (strtolower(substr((string) $g('jk'), 0, 1))) { 'l' => 'L', 'p' => 'P', default => null },
                'status_kawin' => $this->teks(preg_replace('/^\(\d+\)\s*/', '', (string) $g('status_kawin')), 30),
                'pendidikan' => $this->teks($g('pendidikan'), 40),
                'pekerjaan' => $this->teks($g('pekerjaan'), 100),
                'pekerjaan_lain' => $this->teks($g('pekerjaan_lain'), 255),
                'terikat_kldi' => $this->ya($g('terikat_kldi')),
                'nama_kldi' => $this->teks($g('nama_kldi'), 255),
                'ket_kldi' => $this->teks($g('ket_kldi'), 255),
                'telp' => $this->teks($g('telp'), 40),
                'sobat_id' => $this->teks(is_float($s = $g('sobat_id')) ? number_format($s, 0, '', '') : $s, 30),
                'email' => ($e = $this->teks($g('email'), 255)) ? mb_strtolower($e) : null,
                'punya_motor' => $this->ya($g('punya_motor')), 'bisa_motor' => $this->ya($g('bisa_motor')),
                'capi' => $this->ya($g('capi')), 'android' => $this->ya($g('android')),
                'merk_hp' => $this->teks($g('merk_hp'), 100), 'tipe_hp' => $this->teks($g('tipe_hp'), 100),
                'ram_hp' => is_numeric($ram = $g('ram_hp')) ? rtrim(rtrim(number_format((float) $ram, 2, '.', ''), '0'), '.') : $this->teks($ram, 20),
                'bisa_komputer' => $this->ya($g('bisa_komputer')), 'punya_laptop' => $this->ya($g('punya_laptop')),
                'pernah_bps' => $this->ya($g('pernah_bps')) || $pengalaman !== [],
                'pengalaman' => $pengalaman,
                'nik_terverifikasi' => strtolower((string) $g('status_nik')) === 'terverifikasi',
                'jalur_prestasi' => $this->ya($g('jalur_prestasi')),
                'nama_pj' => $this->teks($g('nama_pj'), 255),
                '_baris' => $i + 1,
            ];
        }

        return ['baris' => $baris, 'masalah' => $masalah];
    }

    /** @return array{total:int, baru:int, diperbarui:int, masalah: string[]} */
    public function impor(string $path, string $periode, bool $simpan = true): array
    {
        ['baris' => $baris, 'masalah' => $masalah] = $this->baca($path);
        $hasil = ['total' => count($baris), 'baru' => 0, 'diperbarui' => 0, 'masalah' => $masalah];

        DB::transaction(function () use ($baris, $periode, $simpan, &$hasil) {
            $dilihat = [];
            foreach ($baris as $b) {
                $kunci = $b['sobat_id'] ? 's:'.$b['sobat_id'] : ($b['email'] ? 'e:'.$b['email'] : 't:'.$b['telp'].'|'.mb_strtolower($b['nama']));
                if (isset($dilihat[$kunci])) {
                    $hasil['masalah'][] = 'Baris '.$b['_baris'].' ('.$b['nama'].') sama dengan baris '.$dilihat[$kunci].', dilewati.';

                    continue;
                }
                $dilihat[$kunci] = $b['_baris'];
                unset($b['_baris']);

                $ada = Petugas::where('periode', $periode)->where(fn ($q) => $b['sobat_id'] ? $q->where('sobat_id', $b['sobat_id'])
                    : ($b['email'] ? $q->where('email', $b['email']) : $q->where('telp', $b['telp'])->where('nama', $b['nama'])))->first();
                $ada ? $hasil['diperbarui']++ : $hasil['baru']++;
                if ($simpan) {
                    $ada ? $ada->update($b) : Petugas::create($b + ['periode' => $periode]);
                }
            }
        });

        return $hasil;
    }

    private function teks($v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' || $v === '-' ? null : mb_substr($v, 0, $max);
    }

    private function ya($v): bool
    {
        return in_array(strtolower(trim((string) $v)), ['ya', 'y', 'yes', '1', 'true'], true);
    }

    /** "(040) PANGKAJENE" → ["040", "PANGKAJENE"] */
    private function kode($v): array
    {
        $v = trim((string) $v);
        if ($v === '') {
            return [null, null];
        }

        return preg_match('/^\((\d+)\)\s*(.+)$/', $v, $m) ? [$m[1], mb_substr(str_replace('`', "'", $m[2]), 0, 100)] : [null, mb_substr($v, 0, 100)];
    }

    /** "PANGKAJENE DAN KEPULAUAN, 14 Februari 1986" → ["PANGKAJENE DAN KEPULAUAN", "1986-02-14"] */
    private function ttl(string $v): array
    {
        if ($v === '') {
            return [null, null];
        }
        $pos = mb_strrpos($v, ',');
        $tempat = $pos !== false ? trim(mb_substr($v, 0, $pos)) : null;
        $tgl = trim($pos !== false ? mb_substr($v, $pos + 1) : $v);
        $date = null;
        if (preg_match('/^(\d{1,2})\s+([a-z]+)\s+(\d{4})$/i', $tgl, $m) && isset(self::BULAN[strtolower($m[2])])) {
            $date = Carbon::create((int) $m[3], self::BULAN[strtolower($m[2])], (int) $m[1])->toDateString();
        } elseif (strtotime($tgl)) {
            $date = Carbon::parse($tgl)->toDateString();
        }

        return [$tempat ? mb_substr($tempat, 0, 100) : null, $date];
    }
}
