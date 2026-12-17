<?php

namespace App\Http\Controllers;

use App\Models\SicaturKlasifikasi;
use App\Models\Surat;
use App\Support\Settings;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SuratController extends Controller
{
    public function file(Surat $surat)
    {
        abort_unless($surat->file_path && Storage::disk('local')->exists($surat->file_path), 404);

        return response()->file(Storage::disk('local')->path($surat->file_path), [
            'Content-Disposition' => 'inline; filename="'.addslashes($surat->file_name ?: 'surat').'"',
        ]);
    }

    public function pedoman()
    {
        $path = Settings::get('sicatur_pedoman_file');
        if ($path && Storage::disk('local')->exists($path)) {
            return response()->file(Storage::disk('local')->path($path), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="Buku Pedoman SICATUR.pdf"',
            ]);
        }

        return redirect()->away(Settings::get('sicatur_pedoman_url', config('sicatur.url_pedoman')));
    }

    /** Daftar kode klasifikasi untuk dropdown cari: [{k, u, s}] */
    public function klasifikasi()
    {
        $data = SicaturKlasifikasi::query()->orderBy('sumber', 'desc')->orderBy('urutan')->orderBy('kode')
            ->get(['kode', 'uraian', 'sumber'])
            ->map(fn ($k) => ['k' => $k->kode, 'u' => (string) $k->uraian, 's' => $k->sumber]);

        return response()->json($data)->header('Cache-Control', 'no-store, max-age=0');
    }

    /** Format Excel daftar petugas SK: No | Nama | Jabatan (+ sheet daftar pegawai sebagai rujukan). */
    public function formatPetugas()
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle('Daftar Petugas');
        $ws->setCellValue('A1', 'DAFTAR PETUGAS');
        $ws->setCellValue('A2', 'Lampiran SK: ……………………………………');
        $ws->mergeCells('A1:E1');
        $ws->mergeCells('A2:E2');
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $ws->fromArray(['No', 'Nama', 'Jabatan', 'Jenis Honor', 'Jumlah Honor (Rp)'], null, 'A4');
        $baris = 50;
        for ($i = 1; $i <= $baris; $i++) {
            $ws->setCellValue('A'.(4 + $i), $i);
        }
        $akhir = 4 + $baris;
        $ws->getStyle('A4:E4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0B6FB3']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
        ]);
        $ws->getStyle("A4:E{$akhir}")->getBorders()->getAllBorders()->setBorderStyle('thin');
        $ws->getStyle("A5:A{$akhir}")->getAlignment()->setHorizontal('center');
        $ws->getStyle("D5:D{$akhir}")->getAlignment()->setHorizontal('center');
        $ws->getStyle("E5:E{$akhir}")->getNumberFormat()->setFormatCode('#,##0');

        // Jenis honor: pilihan Per Dokumen / OB (Orang Bulan)
        $v = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation;
        $v->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setErrorTitle('Jenis honor')->setError('Pilih Per Dokumen atau OB.')
            ->setShowInputMessage(true)->setPromptTitle('Jenis honor')->setPrompt('Per Dokumen atau OB (Orang Bulan)')
            ->setFormula1('"Per Dokumen,OB"');
        $ws->setDataValidation("D5:D{$akhir}", $v);
        $n = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation;
        $n->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_DECIMAL)->setOperator(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::OPERATOR_GREATERTHANOREQUAL)
            ->setAllowBlank(true)->setShowErrorMessage(true)->setErrorTitle('Jumlah honor')->setError('Isi angka saja, tanpa "Rp" atau titik.')
            ->setFormula1('0');
        $ws->setDataValidation("E5:E{$akhir}", $n);

        // Baris total
        $t = $akhir + 1;
        $ws->setCellValue("D{$t}", 'Total');
        $ws->setCellValue("E{$t}", "=SUM(E5:E{$akhir})");
        $ws->getStyle("D{$t}:E{$t}")->getFont()->setBold(true);
        $ws->getStyle("E{$t}")->getNumberFormat()->setFormatCode('#,##0');
        $ws->getStyle("D{$t}:E{$t}")->getBorders()->getAllBorders()->setBorderStyle('thin');
        $ws->setCellValue('A'.($t + 2), 'Jenis honor: Per Dokumen = dibayar per dokumen/hasil; OB = Orang Bulan. Jumlah honor diisi angka (Rupiah).');
        $ws->getStyle('A'.($t + 2))->getFont()->setItalic(true)->setSize(9);

        $ws->getColumnDimension('A')->setWidth(6);
        $ws->getColumnDimension('B')->setWidth(38);
        $ws->getColumnDimension('C')->setWidth(40);
        $ws->getColumnDimension('D')->setWidth(16);
        $ws->getColumnDimension('E')->setWidth(20);
        $ws->getRowDimension(4)->setRowHeight(30);
        $ws->freezePane('A5');

        // Rujukan: nama & jabatan pegawai aktif (bisa disalin ke sheet Daftar Petugas)
        $ref = $book->createSheet()->setTitle('Daftar Pegawai');
        $ref->fromArray(['Nama', 'Jabatan'], null, 'A1');
        $ref->getStyle('A1:B1')->getFont()->setBold(true);
        $r = 2;
        foreach (\App\Models\User::pegawai()->orderBy('name')->get(['name', 'username', 'jabatan']) as $u) {
            $ref->fromArray([$u->name ?: $u->username, $u->jabatan], null, 'A'.$r++);
        }
        $ref->getColumnDimension('A')->setWidth(42);
        $ref->getColumnDimension('B')->setWidth(55);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, 'format_daftar_petugas_sk.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Ekspor hasil pencarian Riwayat. */
    public function export(Request $request)
    {
        $jenis = (string) $request->input('jenis', '');
        $kata = trim((string) $request->input('kata', ''));
        $q = Surat::query()
            ->when($jenis !== '', fn ($q) => $q->where('jenis', $jenis))
            ->when($request->input('dari'), fn ($q, $v) => $q->whereDate('tanggal', '>=', $v))
            ->when($request->input('sampai'), fn ($q, $v) => $q->whereDate('tanggal', '<=', $v))
            ->when($kata !== '', function ($q) use ($kata) {
                foreach (preg_split('/\s+/', $kata) as $w) {
                    $q->where(fn ($x) => $x->where('nomor_surat', 'like', "%{$w}%")->orWhere('perihal', 'like', "%{$w}%")
                        ->orWhere('tujuan', 'like', "%{$w}%")->orWhere('pembuat', 'like', "%{$w}%")
                        ->orWhere('klasifikasi', 'like', "%{$w}%")->orWhere('nama_petugas', 'like', "%{$w}%"));
                }
            })
            ->orderBy('jenis')->orderBy('tanggal')->orderBy('nomor_urut')->orderBy('sisip');

        $rows = $q->get()->map(fn (Surat $s) => [
            Surat::labelJenis($s->jenis), $s->no_urut ?: $s->nomor_urut, $s->nomorTampil(), $s->tanggal?->format('d/m/Y'),
            $s->klasifikasi, $s->tim_teknis, $s->jenis_fp, $s->tanggal_fp?->format('d/m/Y'),
            $s->pembuat, $s->tujuan, $s->perihal, $s->nama_petugas, $s->honor,
            $s->tanggal_mulai?->format('d/m/Y'), $s->tanggal_selesai?->format('d/m/Y'), $s->status, $s->link_surat,
        ]);

        return Spreadsheet::download(
            'sicatur_'.($jenis ?: 'semua').'_'.now()->format('Ymd').'.xlsx',
            'Riwayat',
            ['Jenis', 'No Urut', 'Format Nomor', 'Tanggal Surat', 'Kode Klasifikasi', 'Tim Teknis', 'Jenis FP', 'Tanggal FP', 'Pembuat', 'Tujuan Surat',
                'Perihal', 'Nama Petugas', 'Honor', 'Mulai Berlaku', 'Selesai Berlaku', 'Status', 'Link Surat'],
            $rows,
            'SICATUR – Riwayat Nomor',
            'BPS Kabupaten Pangkajene dan Kepulauan · dicetak '.now()->format('d/m/Y H:i')
        );
    }
}
