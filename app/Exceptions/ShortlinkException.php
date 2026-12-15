<?php

namespace App\Exceptions;

use RuntimeException;

/** Galat dari API s.bps.go.id (atau koneksi ke sana). */
class ShortlinkException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly ?string $errorCode = null)
    {
        parent::__construct($message, $status);
    }

    /** Field form yang terkait galat (untuk pesan inline). */
    public function field(): ?string
    {
        return match ($this->errorCode) {
            'invalid_target_url', 'insecure_target_url', 'blocked_target_url' => 'target_url',
            'invalid_keyword', 'keyword_reserved', 'keyword_taken' => 'keyword',
            'invalid_password', 'weak_password' => 'password',
            'invalid_title' => 'title',
            default => null,
        };
    }

    public function isAuth(): bool
    {
        return in_array($this->status, [401, 403], true) || in_array($this->errorCode, ['unauthenticated', 'invalid_token', 'insufficient_scope'], true);
    }

    /** Server tidak tersedia / timeout / koneksi putus → lampiran tetap disimpan tanpa dipendekkan. */
    public function isUnavailable(): bool
    {
        return $this->status === 0 || $this->status >= 500 || $this->errorCode === 'unavailable';
    }
}
