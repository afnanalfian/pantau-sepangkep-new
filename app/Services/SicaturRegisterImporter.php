<?php

namespace App\Services;

use App\Models\Surat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Impor REGISTER (buku agenda) surat per jenis, mis.
 *   Surat_Tugas_2026_BPS_Pangkajene_dan_Kepulauan.xlsx
 *   Surat_Keputusan_2026_…xlsx, BAST_2026_…xlsx
 *
 * Format file: sheet "NOMOR SURAT", baris judul berisi "Nomor Surat", lalu kolom
 * Tanggal Surat (tidak ada di register SK), Derajat pengamanan surat, Klasifikasi Arsip, Perihal.
 *
 *  - Nomor urut, sisipan, klasifikasi & tahun dibaca dari Nomor Surat (mis. B-012.1/73090/VS.330/2026).
 *  - Tanggal: tanggal Excel, "DD/MM/YYYY", atau "18 Nopember 2026". Tahun yang tidak sama dengan tahun
 *    pada nomor (salah ketik, mis. 02/01/2023) disesuaikan. Register SK tidak punya kolom tanggal:
 *    dipakai tanggal yang tertulis di kolom setelah Perihal bila ada.
 *  - Baris yang tanggalnya kosong tetap diimpor dengan tanggal kosong.
 *  - Nomor yang sudah ada: hasil impor sebelumnya diperbarui; nomor yang diterbitkan lewat PANTAU
 *    tidak ditimpa kecuali dipilih "timpa".
 */
class SicaturRegisterImporter
{
    private const BULAN = ['januari' => 1, 'jan' => 1, 'februari' => 2, 'pebruari' => 2, 'feb' => 2, 'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4, 'mei' => 5, 'juni' => 6, 'jun' => 6, 'juli' => 7, 'jul' => 7, 'agustus' => 8, 'agu' => 8, 'agt' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9, 'oktober' => 10, 'okt' => 10, 'november' => 11, 'nopember' => 11, 'nov' => 11, 'nop' => 11,
        'desember' => 12, 'des' => 12];

    /** Tebak jenis surat dari nama file. */
    public static function tebakJenis(string $nama): ?string
    {
        $n = strtolower(preg_replace('/[^a-z]+/i', ' ', $nama));

        return match (true) {
            str_contains($n, 'keputusan') || preg_match('/\bsk\b/', $n) => 'sk',
            str_contains($n, 'bast') || str_contains($n, 'serah terima') => 'bast',
            str_contains($n, 'bapp') => 'bapp',
            str_contains($n, 'pernyataan') => 'sp',
            str_contains($n, 'form permintaan') || preg_match('/\bfp\b/', $n) => 'fp',
            str_contains($n, 'tugas') || preg_match('/\bst\b/', $n) => 'st',
            str_contains($n, 'berita acara') || preg_match('/\bba\b/', $n) => 'ba',
            default => null,
        };
    }

    /**
     * Baca register tanpa menyimpan.
     *
     * @return array{baris: array<int,array>, masalah: array<int,string>}
     */
    public function baca(string $path, string $jenis): array
    {
        if ($jenis === 'fp') {
            return ['baris' => [], 'masalah' => ['Register Form Permintaan belum didukung (nomornya per bulan per tim).']];
        }
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $buku = $reader->load($path);
        $ws = $buku->getSheetByName('NOMOR SURAT') ?? $buku->getSheet(0);

        [$hdrRow, $kol] = $this->header($ws);
        if (! $hdrRow || ! isset($kol['nomor'])) {
            return ['baris' => [], 'masalah' => ['Kolom "Nomor Surat" tidak ditemukan di sheet '.$ws->getTitle().'.']];
        }

        $baris = [];
        $masalah = [];
        $maxRow = $ws->getHighestDataRow();
        for ($r = $hdrRow + 1; $r <= $maxRow; $r++) {
            $nomorTeks = trim((string) $this->nilai($ws, $kol['nomor'], $r));
            if ($nomorTeks === '') {
                continue;
            }
            $p = $this->parseNomor($nomorTeks);
            if (! $p) {
                $masalah[] = "Baris {$r}: format nomor tidak dikenali ({$nomorTeks}).";

                continue;
            }
            $perihal = trim(preg_replace('/\s+/', ' ', (string) $this->nilai($ws, $kol['perihal'] ?? 0, $r)));
            $klasTeks = trim((string) $this->nilai($ws, $kol['klasifikasi'] ?? 0, $r));
            $sifat = trim((string) $this->nilai($ws, $kol['sifat'] ?? 0, $r));

            // Tanggal: kolom tanggal; register SK: cari di kolom setelah Perihal
            $tglMentah = isset($kol['tanggal']) ? $this->nilai($ws, $kol['tanggal'], $r) : null;
            if (($tglMentah === null || $tglMentah === '') && isset($kol['perihal'])) {
                for ($c = $kol['perihal'] + 1; $c <= $kol['perihal'] + 4; $c++) {
                    $v = $this->nilai($ws, $c, $r);
                    if ($v !== null && $v !== '' && $this->tanggal($v, $p['tahun'])) {
                        $tglMentah = $v;
                        break;
                    }
                }
            }
            [$tgl, $diperbaiki] = $this->tanggalTahun($tglMentah, $p['tahun']);

            $baris[] = [
                'row' => $r,
                'nomor_surat' => $nomorTeks,
                'nomor_urut' => $p['urut'],
                'sisip' => $p['sisip'],
                'no_urut' => $p['urutTeks'].($p['sisip'] ? '.'.$p['sisip'] : ''),
                'klasifikasi' => $p['klas'] ?: (preg_match('/^([A-Z]{2}\.?\d{2,3})/', $klasTeks, $m) ? $m[1] : null),
                'tahun' => $p['tahun'],
                'sifat' => $sifat ?: null,
                'perihal' => $perihal !== '' ? mb_substr($perihal, 0, 2000) : '-',
                'tanggal' => $tgl,
                'diperbaiki' => $diperbaiki,
            ];
        }

        usort($baris, fn ($a, $b) => [$a['nomor_urut'], $a['sisip']] <=> [$b['nomor_urut'], $b['sisip']]);

        // Nomor ganda di register
        $ganda = collect($baris)->groupBy(fn ($b) => $b['tahun'].'-'.$b['nomor_urut'].'.'.$b['sisip'])->filter(fn ($g) => $g->count() > 1);
        foreach ($ganda as $g) {
            $masalah[] = 'Nomor '.$g->first()['nomor_surat'].' tertulis '.$g->count().' kali; hanya baris terakhir yang dipakai.';
        }

        return ['baris' => $baris, 'masalah' => $masalah];
    }

    /**
     * @return array{jenis:string,total:int,baru:int,diperbarui:int,dilewati:int,tanpaTanggal:int,diperbaiki:int,konflik:array,masalah:array}
     */
    public function impor(string $path, string $jenis, bool $timpa = false, bool $simpan = true): array
    {
        abort_unless(config("sicatur.jenis.{$jenis}"), 422, 'Jenis surat tidak dikenal.');
        ['baris' => $baris, 'masalah' => $masalah] = $this->baca($path, $jenis);
        $hasil = ['jenis' => $jenis, 'total' => count($baris), 'baru' => 0, 'diperbarui' => 0, 'dilewati' => 0,
            'tanpaTanggal' => collect($baris)->whereNull('tanggal')->count(),
            'diperbaiki' => collect($baris)->where('diperbaiki', true)->count(),
            'konflik' => [], 'masalah' => $masalah,
            'rentang' => $baris ? [collect($baris)->min('nomor_urut'), collect($baris)->max('nomor_urut')] : null];

        $proses = function () use ($baris, $jenis, $timpa, $simpan, &$hasil) {
            foreach ($baris as $b) {
                $grup = (string) $b['tahun'];
                $ada = Surat::withTrashed()->where(['jenis' => $jenis, 'grup' => $grup, 'nomor_urut' => $b['nomor_urut'], 'sisip' => $b['sisip']])->first();
                $dariImpor = $ada && str_starts_with((string) $ada->keterangan, 'Diimpor');
                if ($ada && ! $dariImpor && ! $timpa) {
                    $hasil['dilewati']++;
                    if (count($hasil['konflik']) < 50) {
                        $hasil['konflik'][] = $b['nomor_surat'].' sudah diterbitkan lewat PANTAU'.($ada->trashed() ? ' (dihapus)' : '').': “'.mb_strimwidth($ada->perihal, 0, 60, '…').'”';
                    }

                    continue;
                }
                $ada ? $hasil['diperbarui']++ : $hasil['baru']++;
                if (! $simpan) {
                    continue;
                }
                $data = [
                    'tanggal' => $b['tanggal'],
                    'tahun' => $b['tahun'],
                    'no_urut' => $b['no_urut'],
                    'nomor_surat' => $b['nomor_surat'],
                    'lengkap' => true,
                    'sifat' => $b['sifat'] ? mb_substr($b['sifat'], 0, 30) : null,
                    'klasifikasi' => $b['klasifikasi'],
                    'perihal' => $b['perihal'],
                    'keterangan' => 'Diimpor dari register '.config("sicatur.jenis.{$jenis}.label").' '.$b['tahun'].($b['tanggal'] ? '' : ' (tanggal kosong di register)'),
                    'deleted_at' => null,
                ];
                if ($ada) {
                    $ada->forceFill($data)->save();
                } else {
                    Surat::create($data + ['jenis' => $jenis, 'grup' => (string) $b['tahun'], 'nomor_urut' => $b['nomor_urut'],
                        'sisip' => $b['sisip'], 'pembuat' => 'Register manual']);
                }
            }
        };

        $simpan ? DB::transaction($proses) : $proses();

        return $hasil;
    }

    // ------------------------------------------------------------------

    /** Cari baris judul ("Nomor Surat") dan posisi kolom. */
    private function header(Worksheet $ws): array
    {
        $maxCol = min(40, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($ws->getHighestDataColumn()));
        for ($r = 1; $r <= 12; $r++) {
            $kol = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $t = strtolower(trim(preg_replace('/\s+/', ' ', (string) $this->nilai($ws, $c, $r))));
                if ($t === '') {
                    continue;
                }
                match (true) {
                    str_starts_with($t, 'nomor surat') || $t === 'nomor' => $kol['nomor'] ??= $c,
                    str_starts_with($t, 'tanggal') => $kol['tanggal'] ??= $c,
                    str_contains($t, 'derajat') || str_starts_with($t, 'sifat') => $kol['sifat'] ??= $c,
                    str_contains($t, 'klasifikasi') => $kol['klasifikasi'] ??= $c,
                    str_starts_with($t, 'perihal') || str_starts_with($t, 'hal') => $kol['perihal'] ??= $c,
                    default => null,
                };
            }
            if (isset($kol['nomor'])) {
                return [$r, $kol];
            }
        }

        return [null, []];
    }

    private function nilai(Worksheet $ws, int $c, int $r): mixed
    {
        if ($c < 1 || ! $ws->cellExists([$c, $r])) {
            return null;
        }
        $cell = $ws->getCell([$c, $r]);
        $v = $cell->getValue();
        if (is_string($v) && str_starts_with($v, '=')) {
            $v = $cell->getOldCalculatedValue();
        }

        return $v;
    }

    /** B-012/73090/VS.330/2026 · B-012.1/… · BAST-012/… · NOMOR 12 TAHUN 2026 */
    public function parseNomor(string $s): ?array
    {
        $s = strtoupper(trim(preg_replace('/\s+/', ' ', $s)));
        if (preg_match('#^([A-Z]+)\s*-\s*(\d+)(?:\.(\d+))?\s*/\s*[^/]+/\s*([^/]+?)\s*/\s*(\d{4})$#', $s, $m)) {
            return ['urut' => (int) $m[2], 'urutTeks' => $m[2], 'sisip' => (int) ($m[3] ?? 0), 'klas' => $m[4], 'tahun' => (int) $m[5]];
        }
        if (preg_match('#^NOMOR\s+(\d+)(?:\.(\d+))?\s+TAHUN\s+(\d{4})$#', $s, $m)) {
            return ['urut' => (int) $m[1], 'urutTeks' => $m[1], 'sisip' => (int) ($m[2] ?? 0), 'klas' => null, 'tahun' => (int) $m[3]];
        }

        return null;
    }

    /** @return array{0:?string,1:bool} [Y-m-d, tahun disesuaikan?] */
    private function tanggalTahun(mixed $v, int $tahun): array
    {
        $t = $this->tanggal($v, $tahun);
        if (! $t) {
            return [null, false];
        }
        // Salah ketik tahun (mis. 2023 pada register 2026). Tanggal 31 Des tahun sebelumnya dibiarkan.
        if ($t->year !== $tahun && ! ($t->year === $tahun - 1 && $t->month === 12)) {
            return [$t->copy()->year($tahun)->toDateString(), true];
        }

        return [$t->toDateString(), false];
    }

    private function tanggal(mixed $v, int $tahun): ?Carbon
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            if ($v instanceof \DateTimeInterface) {
                return Carbon::instance($v)->startOfDay();
            }
            if (is_numeric($v) && $v > 20000 && $v < 80000) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $v))->startOfDay();
            }
            $s = strtolower(trim((string) $v));
            if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2,4})$#', $s, $m)) {
                $y = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];

                return Carbon::create($y, (int) $m[2], (int) $m[1])->startOfDay();
            }
            if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $s, $m)) {
                return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
            }
            if (preg_match('#^(\d{1,2})\s+([a-z]+)\.?\s+(\d{4})$#', $s, $m) && isset(self::BULAN[$m[2]])) {
                return Carbon::create((int) $m[3], self::BULAN[$m[2]], (int) $m[1])->startOfDay();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
