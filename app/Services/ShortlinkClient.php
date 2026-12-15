<?php

namespace App\Services;

use App\Exceptions\ShortlinkException;
use App\Models\User;
use App\Notifications\PantauNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Proksi server ke API Shortlink BPS (https://s.bps.go.id/-/api/v1).
 * Token sbps_ hanya dibaca dari konfigurasi server; browser tidak pernah memanggil API ini langsung.
 * Bentuk respons dinormalkan di normalize() agar perbedaan kecil nama field tidak merusak aplikasi.
 */
class ShortlinkClient
{
    public const CACHE_KEY = 'sbps.links.all';

    public function enabled(): bool
    {
        return filled(config('services.sbps.token'));
    }

    public function shortDomain(): string
    {
        return (string) config('services.sbps.short_domain', 's.bps.go.id');
    }

    public function isShortUrl(string $url): bool
    {
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));

        return $host === Str::lower($this->shortDomain());
    }

    /* ------------------------------------------------------------- API */

    public function me(): array
    {
        return $this->json(fn () => $this->http()->get('/me'));
    }

    /** Semua link milik token (beberapa halaman), di-cache 60 detik. */
    public function all(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, 60, function () {
            $out = [];
            for ($page = 1; $page <= 40; $page++) {
                $json = $this->json(fn () => $this->http()->get('/links', ['page' => $page, 'per_page' => 100, 'sort' => 'created_at', 'order' => 'desc']));
                $rows = $json['data'] ?? $json['links'] ?? $json['items'] ?? (array_is_list($json) ? $json : []);
                foreach ($rows as $r) {
                    $out[] = $this->normalize($r);
                }
                $last = $json['meta']['last_page'] ?? $json['meta']['total_pages'] ?? $json['last_page'] ?? $json['pagination']['last_page'] ?? null;
                if (count($rows) < 100 || ($last && $page >= (int) $last) || array_is_list($json)) {
                    break;
                }
            }

            return $out;
        });
    }

    public function create(string $target, ?string $keyword = null, ?string $title = null, ?string $password = null): array
    {
        $body = array_filter(['target_url' => $target, 'keyword' => $keyword, 'title' => $title, 'password' => $password], fn ($v) => $v !== null && $v !== '');
        $link = $this->normalize($this->unwrap($this->json(fn () => $this->http()->post('/links', $body))));
        Cache::forget(self::CACHE_KEY);

        return $link;
    }

    public function update(int|string $id, array $fields): array
    {
        $link = $this->normalize($this->unwrap($this->json(fn () => $this->http()->patch('/links/'.$id, $fields))));
        Cache::forget(self::CACHE_KEY);

        return $link;
    }

    public function delete(int|string $id): void
    {
        $this->json(fn () => $this->http()->delete('/links/'.$id));
        Cache::forget(self::CACHE_KEY);
    }

    /* ------------------------------------------------------------- Bantuan */

    /** Aturan URL tujuan (sesuai dokumentasi API) – dicek dulu sebelum memanggil API. */
    public function targetError(string $url): ?string
    {
        if (mb_strlen($url) > 2048) {
            return 'URL tujuan maksimal 2048 karakter.';
        }
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return 'Format URL tidak valid.';
        }
        $scheme = Str::lower((string) parse_url($url, PHP_URL_SCHEME));
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        if ($host === 'localhost' || Str::startsWith($host, ['127.', '169.254.', '0.'])) {
            return 'Alamat lokal tidak bisa dipendekkan.';
        }
        $internal = Str::endsWith($host, '.bps.go.id') || $host === 'bps.go.id' || filter_var($host, FILTER_VALIDATE_IP);
        if ($scheme !== 'https' && ! ($scheme === 'http' && $internal)) {
            return 'URL tujuan harus diawali https:// (http:// hanya untuk *.bps.go.id / jaringan internal).';
        }

        return null;
    }

    public static function keywordError(?string $keyword): ?string
    {
        if ($keyword === null || $keyword === '') {
            return null;
        }

        return preg_match('/^(?!-)[A-Za-z0-9_-]{3,64}$/', $keyword) ? null
            : 'Shortlink 3–64 karakter (huruf, angka, _ atau -) dan tidak boleh diawali tanda -.';
    }

    public static function passwordError(?string $pw): ?string
    {
        if ($pw === null || $pw === '') {
            return null;
        }
        $jenis = (int) preg_match('/[A-Z]/', $pw) + (int) preg_match('/[a-z]/', $pw) + (int) preg_match('/\d/', $pw) + (int) preg_match('/[^A-Za-z0-9]/', $pw);

        return mb_strlen($pw) >= 8 && mb_strlen($pw) <= 128 && $jenis >= 3 ? null
            : 'Password 8–128 karakter, gabungan minimal 3 dari: huruf besar, huruf kecil, angka, simbol.';
    }

    /** Pesan berbahasa Indonesia untuk kode galat API. */
    public static function pesan(ShortlinkException $e): string
    {
        return match ($e->errorCode) {
            'invalid_target_url' => 'URL tujuan tidak valid.',
            'insecure_target_url' => 'URL tujuan harus https://.',
            'blocked_target_url' => 'URL tujuan diblokir oleh layanan shortlink.',
            'invalid_keyword' => 'Format shortlink tidak valid.',
            'keyword_reserved' => 'Shortlink itu dicadangkan sistem. Pilih yang lain.',
            'keyword_taken' => 'Shortlink sudah dipakai. Ganti atau kosongkan agar dibuat otomatis.',
            'unauthenticated', 'invalid_token', 'insufficient_scope' => 'Token layanan shortlink tidak valid. Admin sudah diberi tahu.',
            'unavailable' => 'Layanan s.bps.go.id sedang tidak tersedia. Coba lagi nanti.',
            default => $e->isUnavailable() ? 'Layanan s.bps.go.id tidak dapat dihubungi. Coba lagi nanti.' : ($e->getMessage() ?: 'Permintaan ke s.bps.go.id gagal.'),
        };
    }

    /**
     * Bentuk link yang dipakai PANTAU:
     * id, keyword, short_url, target_url, title, clicks, is_active, has_password, created_at
     */
    public function normalize(array $r): array
    {
        $keyword = (string) ($r['keyword'] ?? $r['slug'] ?? $r['code'] ?? '');
        $status = $r['status'] ?? null;

        return [
            'id' => $r['id'] ?? $r['link_id'] ?? null,
            'keyword' => $keyword,
            'short_url' => (string) ($r['short_url'] ?? $r['shortlink'] ?? $r['short'] ?? ($keyword !== '' ? 'https://'.$this->shortDomain().'/'.$keyword : '')),
            'target_url' => (string) ($r['target_url'] ?? $r['target'] ?? $r['long_url'] ?? $r['url'] ?? ''),
            'title' => $r['title'] ?? null,
            'clicks' => (int) ($r['clicks'] ?? $r['click_count'] ?? $r['clicks_count'] ?? $r['visits'] ?? 0),
            'is_active' => (bool) ($r['is_active'] ?? $r['active'] ?? ($status === null ? true : in_array($status, ['active', 'aktif', 1, true], true))),
            'has_password' => (bool) ($r['has_password'] ?? $r['password_protected'] ?? $r['is_protected'] ?? $r['protected'] ?? false),
            'created_at' => $r['created_at'] ?? null,
        ];
    }

    private function unwrap(array $json): array
    {
        return isset($json['data']) && is_array($json['data']) && ! array_is_list($json['data']) ? $json['data']
            : (isset($json['link']) && is_array($json['link']) ? $json['link'] : $json);
    }

    private function http(): PendingRequest
    {
        if (! $this->enabled()) {
            throw new ShortlinkException('Layanan shortlink belum diatur (SBPS_TOKEN kosong).', 0, 'not_configured');
        }

        return Http::baseUrl(config('services.sbps.base_url'))
            ->withToken((string) config('services.sbps.token'))
            ->acceptJson()->asJson()
            ->timeout(max(2, (int) config('services.sbps.timeout', 8)))->connectTimeout(4);
    }

    /** Jalankan permintaan & ubah galat jadi ShortlinkException. */
    private function json(Response|callable $resp): array
    {
        try {
            $r = $resp instanceof Response ? $resp : $resp();
        } catch (ConnectionException $e) {
            throw new ShortlinkException('Tidak dapat terhubung ke s.bps.go.id.', 0, 'unavailable');
        }
        if ($r->successful()) {
            return $r->status() === 204 ? [] : (array) ($r->json() ?? []);
        }
        $j = (array) ($r->json() ?? []);
        $err = $j['error'] ?? null;
        $code = is_array($err) ? ($err['code'] ?? null) : (is_string($err) ? $err : ($j['code'] ?? null));
        $msg = is_array($err) ? ($err['message'] ?? '') : ($j['message'] ?? '');
        $e = new ShortlinkException((string) $msg, $r->status(), $code);
        if ($e->isAuth()) {
            $this->laporTokenBermasalah($e);
        }
        throw $e;
    }

    /** 401/403: catat di log & beri tahu admin (maks. sekali per 6 jam). */
    private function laporTokenBermasalah(ShortlinkException $e): void
    {
        Log::error('Shortlink BPS: token ditolak', ['status' => $e->status, 'code' => $e->errorCode, 'message' => $e->getMessage()]);
        if (Cache::add('sbps.auth-alert', 1, now()->addHours(6))) {
            $n = new PantauNotification('info', 'Token Shortlink BPS bermasalah',
                'API s.bps.go.id menolak token ('.($e->errorCode ?: 'HTTP '.$e->status).'). Periksa SBPS_TOKEN di server.', route('portal.shortlink'));
            User::where('is_admin', true)->where('is_active', true)->get()->each->notify($n);
        }
    }
}
