<?php

namespace App\Http\Controllers;

use App\Livewire\Rekrutmen\Index;
use App\Models\Rekrutmen\Petugas;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Unduh data petugas (sesuai filter halaman Data petugas) ke Excel. */
class RekrutmenEksporController extends Controller
{
    public function __invoke(Request $r)
    {
        $f = new Index;
        $f->periode = (string) $r->query('periode', '');
        $f->cari = (string) $r->query('q', '');
        foreach (['kecamatan', 'desa', 'posisi', 'jk', 'pendidikan', 'rekomendasi', 'penawaran', 'pengalaman', 'kldi', 'umurMin', 'umurMax'] as $k) {
            $f->{$k} = (string) $r->query($k, '');
        }
        $f->siap = array_values((array) $r->query('siap', []));
        $rows = $f->query()->with('direkomendasikanOleh', 'penawaranOleh')->orderBy('kec_kode')->orderBy('desa_kode')->orderBy('nama')->get();

        $head = ['No', 'Nama', 'Posisi', 'Sobat ID', 'Jenis Kelamin', 'Umur', 'Tanggal Lahir', 'Pendidikan', 'Pekerjaan', 'Kecamatan', 'Desa/Kel', 'Alamat',
            'No HP', 'Email', 'Pernah Pendataan BPS', 'Pengalaman Survei', 'CAPI', 'Punya Motor', 'Bisa Naik Motor', 'HP Android', 'Merk/Tipe HP', 'RAM HP',
            'Bisa Komputer', 'Punya Laptop', 'Terikat KLDI', 'Nama KLDI', 'NIK Terverifikasi', 'Rekomendasi', 'Direkomendasikan Oleh', 'Status Penawaran', 'Penawaran Diubah Oleh'];
        $yt = fn ($b) => $b ? 'Ya' : 'Tidak';
        $data = [$head];
        foreach ($rows as $i => $p) {
            $data[] = [$i + 1, $p->nama, $p->posisi, $p->sobat_id ? (string) $p->sobat_id : '', $p->jkLabel(), $p->umur, $p->tanggal_lahir?->format('d/m/Y'), $p->pendidikan,
                $p->pekerjaan, $p->kecamatan, $p->desa, $p->alamat, $p->telpTampil(), $p->email, $yt($p->pernah_bps), implode(', ', $p->pengalaman ?? []),
                $yt($p->capi), $yt($p->punya_motor), $yt($p->bisa_motor), $yt($p->android), trim($p->merk_hp.' '.$p->tipe_hp), $p->ram_hp,
                $yt($p->bisa_komputer), $yt($p->punya_laptop), $yt($p->terikat_kldi), $p->nama_kldi, $yt($p->nik_terverifikasi),
                $p->direkomendasikan() ? 'Direkomendasikan' : 'Belum', $p->direkomendasikanOleh?->display_name, Petugas::PENAWARAN[$p->penawaran]['label'] ?? $p->penawaran,
                $p->penawaranOleh?->display_name];
        }

        $ss = new Spreadsheet;
        $sh = $ss->getActiveSheet()->setTitle('Petugas');
        $sh->fromArray($data, null, 'A1', true);
        $sh->getStyle('D:D')->getNumberFormat()->setFormatCode('@');
        $sh->getStyle('M:M')->getNumberFormat()->setFormatCode('@');
        foreach ($rows as $i => $p) {
            $sh->setCellValueExplicit('D'.($i + 2), (string) $p->sobat_id, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sh->setCellValueExplicit('M'.($i + 2), (string) $p->telpTampil(), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $sh->getStyle('A1:AE1')->getFont()->setBold(true);
        $sh->freezePane('C2');
        $sh->setAutoFilter('A1:AE'.(count($data)));
        foreach (range(1, count($head)) as $c) {
            $sh->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        $nama = 'Petugas_'.preg_replace('/\W+/', '_', $f->periode ?: 'rekrutmen').'_'.now()->format('Ymd').'.xlsx';

        return response()->streamDownload(fn () => (new Xlsx($ss))->save('php://output'), $nama,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
