<?php

namespace App\Livewire\Portal;

use App\Exceptions\ShortlinkException;
use App\Livewire\Concerns\Toasts;
use App\Models\Shortlink as ShortlinkLog;
use App\Models\TaskAttachment;
use App\Services\ShortlinkClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Menu Shortlink (Portal Inovasi): kelola shortlink s.bps.go.id milik kantor lewat proksi server.
 * Semua pegawai bisa membuat; ubah/hapus hanya pembuat (tercatat di PANTAU) atau admin.
 */
#[Title('Shortlink BPS')]
#[Layout('layouts.portal')]
class Shortlink extends Component
{
    use Toasts;

    // ---- Buat ----
    public string $target = '';

    public string $keyword = '';

    public string $judul = '';

    public bool $pakaiPassword = false;

    public string $password = '';

    public ?array $hasil = null;

    // ---- Daftar ----
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'semua')]
    public string $status = 'semua'; // semua | aktif | nonaktif

    #[Url(except: 'terbaru')]
    public string $urut = 'terbaru'; // terbaru | klik | keyword

    #[Url(except: 'semua')]
    public string $milik = 'semua'; // semua | saya

    public int $halaman = 1;

    public int $perHal = 15;

    public ?string $galat = null;

    // ---- Ubah / hapus ----
    public ?string $eId = null;

    public string $eKeyword = '';

    public string $eTarget = '';

    public string $eJudul = '';

    public bool $eAktif = true;

    public bool $eHapusPassword = false;

    public string $ePassword = '';

    public ?string $hapusId = null;

    private function sl(): ShortlinkClient
    {
        return app(ShortlinkClient::class);
    }

    public function updated(string $prop): void
    {
        if (in_array($prop, ['search', 'status', 'urut', 'milik'], true)) {
            $this->halaman = 1;
        }
    }

    #[Computed]
    public function semua(): array
    {
        $this->galat = null;
        if (! $this->sl()->enabled()) {
            return [];
        }
        try {
            return $this->sl()->all();
        } catch (ShortlinkException $e) {
            $this->galat = ShortlinkClient::pesan($e);

            return [];
        }
    }

    /** Catatan pembuat dari PANTAU, per id link s.bps.go.id */
    #[Computed]
    public function catatan()
    {
        return ShortlinkLog::with('user:id,name,username', 'task:id,code')->get()->keyBy('sbps_link_id');
    }

    #[Computed]
    public function metrik(): array
    {
        $all = collect($this->semua);

        return [
            'total' => $all->count(),
            'aktif' => $all->where('is_active', true)->count(),
            'password' => $all->where('has_password', true)->count(),
            'klik' => $all->sum('clicks'),
        ];
    }

    #[Computed]
    public function daftar(): array
    {
        $q = mb_strtolower(trim($this->search));
        $catatan = $this->catatan;
        $rows = collect($this->semua)
            ->when($q !== '', fn ($c) => $c->filter(fn ($l) => str_contains(mb_strtolower($l['keyword'].' '.$l['title'].' '.$l['target_url'].' '.$l['short_url']), $q)))
            ->when($this->status !== 'semua', fn ($c) => $c->where('is_active', $this->status === 'aktif'))
            ->when($this->milik === 'saya', fn ($c) => $c->filter(fn ($l) => $catatan->get($l['id'])?->user_id === Auth::id()));
        $rows = (match ($this->urut) {
            'klik' => $rows->sortByDesc('clicks'),
            'keyword' => $rows->sortBy(fn ($l) => mb_strtolower($l['keyword'])),
            default => $rows->sortByDesc(fn ($l) => [$l['created_at'] ?? '', $l['id']]),
        })->values();
        $last = max(1, (int) ceil($rows->count() / $this->perHal));
        $this->halaman = min(max(1, $this->halaman), $last);

        return ['rows' => $rows->forPage($this->halaman, $this->perHal)->values()->all(), 'total' => $rows->count(), 'last' => $last];
    }

    public function bolehUbah(array $l): bool
    {
        $u = Auth::user();

        return $u->is_admin || $this->catatan->get($l['id'])?->user_id === $u->id;
    }

    public function muatUlang(): void
    {
        try {
            $this->sl()->all(true);
            unset($this->semua);
            $this->toast('Daftar shortlink dimuat ulang.');
        } catch (ShortlinkException $e) {
            $this->toast(ShortlinkClient::pesan($e), 'error');
        }
    }

    public function cekToken(): void
    {
        abort_unless(Auth::user()->is_admin, 403);
        try {
            $me = $this->sl()->me();
            $nama = $me['data']['name'] ?? $me['name'] ?? $me['user']['name'] ?? $me['data']['user']['name'] ?? null;
            $this->toast('Token aktif'.($nama ? ' · akun '.$nama : '').'.');
        } catch (ShortlinkException $e) {
            $this->toast(ShortlinkClient::pesan($e), 'error');
        }
    }

    /* ---------------------------------------------------------- Buat */

    public function buat(): void
    {
        $this->resetErrorBag();
        $this->hasil = null;
        $target = trim($this->target);
        $keyword = trim($this->keyword);
        $this->validate(['target' => 'required|string|max:2048', 'judul' => 'nullable|string|max:255'], [], ['target' => 'URL tujuan', 'judul' => 'judul']);
        if ($target !== '' && ! preg_match('#^https?://#i', $target)) {
            $target = 'https://'.$target;
        }
        $err = array_filter([
            'target' => $this->sl()->isShortUrl($target) ? 'Ini sudah shortlink '.$this->sl()->shortDomain().'.' : $this->sl()->targetError($target),
            'keyword' => ShortlinkClient::keywordError($keyword),
            'password' => $this->pakaiPassword ? (ShortlinkClient::passwordError($this->password) ?? ($this->password === '' ? 'Isi password atau matikan opsi password.' : null)) : null,
        ]);
        foreach ($err as $k => $m) {
            $this->addError($k, $m);
        }
        if ($err) {
            return;
        }

        try {
            $l = $this->sl()->create($target, $keyword ?: null, trim($this->judul) ?: null, $this->pakaiPassword ? $this->password : null);
        } catch (ShortlinkException $e) {
            $this->tampilkanGalat($e, ['target_url' => 'target', 'keyword' => 'keyword', 'password' => 'password', 'title' => 'judul']);

            return;
        }
        if ($l['id']) {
            ShortlinkLog::updateOrCreate(['sbps_link_id' => $l['id']], [
                'keyword' => $l['keyword'], 'short_url' => $l['short_url'], 'target_url' => $target,
                'title' => trim($this->judul) ?: null, 'user_id' => Auth::id(), 'sumber' => 'menu',
            ]);
        }
        $this->hasil = array_merge($l, ['target_url' => $l['target_url'] ?: $target]);
        $this->reset(['target', 'keyword', 'judul', 'pakaiPassword', 'password']);
        unset($this->semua, $this->catatan);
        $this->toast('Shortlink dibuat.');
    }

    /* ---------------------------------------------------------- Ubah */

    private function cari(string $id): array
    {
        $l = collect($this->semua)->first(fn ($x) => (string) $x['id'] === $id);
        abort_unless($l, 404);
        abort_unless($this->bolehUbah($l), 403, 'Hanya pembuat atau admin yang bisa mengubah shortlink ini.');

        return $l;
    }

    public function bukaUbah(string $id): void
    {
        $l = $this->cari($id);
        $this->resetErrorBag();
        $this->eId = $id;
        $this->eKeyword = $l['keyword'];
        $this->eTarget = $l['target_url'];
        $this->eJudul = (string) $l['title'];
        $this->eAktif = $l['is_active'];
        $this->eHapusPassword = false;
        $this->ePassword = '';
    }

    public function tutupUbah(): void
    {
        $this->reset(['eId', 'eKeyword', 'eTarget', 'eJudul', 'eAktif', 'eHapusPassword', 'ePassword']);
        $this->resetErrorBag();
    }

    public function simpanUbah(): void
    {
        $l = $this->cari((string) $this->eId);
        $this->resetErrorBag();
        $target = trim($this->eTarget);
        $err = array_filter([
            'eTarget' => $target === '' ? 'URL tujuan wajib diisi.' : $this->sl()->targetError($target),
            'eKeyword' => trim($this->eKeyword) === '' ? 'Shortlink wajib diisi.' : ShortlinkClient::keywordError(trim($this->eKeyword)),
            'eJudul' => mb_strlen($this->eJudul) > 255 ? 'Judul maksimal 255 karakter.' : null,
            'ePassword' => ShortlinkClient::passwordError($this->ePassword),
        ]);
        foreach ($err as $k => $m) {
            $this->addError($k, $m);
        }
        if ($err) {
            return;
        }

        // Kirim hanya yang berubah
        $f = [];
        if (trim($this->eKeyword) !== $l['keyword']) {
            $f['keyword'] = trim($this->eKeyword);
        }
        if ($target !== $l['target_url']) {
            $f['target_url'] = $target;
        }
        if (trim($this->eJudul) !== (string) $l['title']) {
            $f['title'] = trim($this->eJudul);
        }
        if ($this->eAktif !== $l['is_active']) {
            $f['is_active'] = $this->eAktif;
        }
        if ($this->ePassword !== '') {
            $f['password'] = $this->ePassword;
        } elseif ($this->eHapusPassword && $l['has_password']) {
            $f['clear_password'] = true;
        }
        if (! $f) {
            $this->tutupUbah();
            $this->toast('Tidak ada perubahan.', 'info');

            return;
        }

        try {
            $baru = $this->sl()->update($l['id'], $f);
        } catch (ShortlinkException $e) {
            $this->tampilkanGalat($e, ['target_url' => 'eTarget', 'keyword' => 'eKeyword', 'password' => 'ePassword', 'title' => 'eJudul']);

            return;
        }

        $short = $baru['short_url'] ?: 'https://'.$this->sl()->shortDomain().'/'.($f['keyword'] ?? $l['keyword']);
        ShortlinkLog::where('sbps_link_id', $l['id'])->update(array_filter([
            'keyword' => $f['keyword'] ?? null, 'short_url' => isset($f['keyword']) ? $short : null,
            'target_url' => $f['target_url'] ?? null, 'title' => $f['title'] ?? null,
        ], fn ($v) => $v !== null));
        if (isset($f['keyword'])) {
            // Lampiran tugas yang memakai link ini ikut memakai alamat baru
            TaskAttachment::where('sbps_link_id', $l['id'])->update(['url' => $short, 'short_url' => $short]);
        }
        $this->tutupUbah();
        unset($this->semua, $this->catatan);
        $this->toast('Shortlink diperbarui.');
    }

    /* ---------------------------------------------------------- Hapus */

    public function bukaHapus(string $id): void
    {
        $this->cari($id);
        $this->hapusId = $id;
    }

    public function hapus(): void
    {
        $l = $this->cari((string) $this->hapusId);
        try {
            $this->sl()->delete($l['id']);
        } catch (ShortlinkException $e) {
            if ($e->status !== 404) {
                $this->toast(ShortlinkClient::pesan($e), 'error');

                return;
            }
        }
        // Lampiran tugas kembali memakai URL aslinya
        TaskAttachment::where('sbps_link_id', $l['id'])->get()->each(fn ($a) => $a->update([
            'url' => $a->original_url ?: $l['target_url'], 'short_url' => null, 'sbps_link_id' => null, 'shorten_status' => null,
        ]));
        ShortlinkLog::where('sbps_link_id', $l['id'])->delete();
        $this->hapusId = null;
        unset($this->semua, $this->catatan);
        $this->toast('Shortlink '.$l['keyword'].' dihapus.');
    }

    private function tampilkanGalat(ShortlinkException $e, array $petaField): void
    {
        $field = $e->field();
        if ($field && isset($petaField[$field])) {
            $this->addError($petaField[$field], ShortlinkClient::pesan($e));
        } else {
            $this->toast(ShortlinkClient::pesan($e), 'error');
        }
    }

    public function render()
    {
        return view('livewire.portal.shortlink', [
            'aktif' => $this->sl()->enabled(),
            'domain' => $this->sl()->shortDomain(),
        ]);
    }
}
