<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan internal shortlink yang dibuat lewat PANTAU (pembuat, tugas asal). Data utama tetap di s.bps.go.id. */
class Shortlink extends Model
{
    protected $fillable = ['sbps_link_id', 'keyword', 'short_url', 'target_url', 'title', 'user_id', 'task_id', 'task_attachment_id', 'sumber'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withTrashed();
    }
}
