<?php

namespace App\Services;

use App\Jobs\SyncAttachmentToDrive;
use App\Models\Shortlink;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AttachmentService
{
    public function __construct(private GoogleDriveService $drive) {}

    public function storeFile(Task $task, UploadedFile $file, string $category, User $user, ?string $folderLabel = null): TaskAttachment
    {
        $original = $file->getClientOriginalName() ?: ('file.'.$file->extension());
        $ext = Str::lower(pathinfo($original, PATHINFO_EXTENSION) ?: $file->extension());
        $path = $file->storeAs('attachments/'.$task->id, Str::uuid().($ext ? '.'.$ext : ''), 'local');

        $attachment = $task->attachments()->create([
            'user_id' => $user->id,
            'category' => $category,
            'kind' => 'file',
            'name' => Str::limit($original, 250, ''),
            'folder_label' => $folderLabel,
            'local_path' => $path,
            'mime' => $file->getMimeType() ?: $file->getClientMimeType(),
            'size' => $file->getSize() ?: 0,
            'sync_status' => $this->drive->enabled() ? 'pending' : 'local',
        ]);

        if ($attachment->sync_status === 'pending') {
            SyncAttachmentToDrive::dispatch($attachment->id);
        }
        $this->afterOutput($task, $category, $user);

        return $attachment;
    }

    public function addLink(Task $task, string $url, ?string $name, string $category, User $user): TaskAttachment
    {
        if (! Str::startsWith($url, ['http://', 'https://'])) {
            $url = 'https://'.$url;
        }

        $attachment = $task->attachments()->create([
            'user_id' => $user->id,
            'category' => $category,
            'kind' => 'link',
            'name' => $name ?: Str::limit(preg_replace('#^https?://#', '', $url), 80),
            'url' => $url,
            'original_url' => $url,
            'sync_status' => 'synced',
        ]);
        $this->shorten($attachment, $user);
        $this->afterOutput($task, $category, $user);

        return $attachment;
    }

    /**
     * Pendekkan link lampiran lewat s.bps.go.id. Tidak pernah menggagalkan penyimpanan lampiran:
     * bila layanan bermasalah, lampiran tetap memakai URL asli dengan status "failed" (bisa "Pendekkan ulang").
     */
    public function shorten(TaskAttachment $a, User $user): TaskAttachment
    {
        $sl = app(ShortlinkClient::class);
        if ($a->kind !== 'link' || ! $sl->enabled() || ! config('services.sbps.auto_shorten', true)) {
            return $a;
        }
        $asli = $a->original_url ?: $a->url;
        if ($sl->isShortUrl($asli)) {
            $a->update(['short_url' => $asli, 'shorten_status' => 'skipped', 'shorten_error' => null]);

            return $a;
        }
        if ($err = $sl->targetError($asli)) {
            $a->update(['shorten_status' => 'failed', 'shorten_error' => $err]);

            return $a;
        }

        $task = $a->task;
        $label = TaskAttachment::CATEGORIES[$a->category]['label'] ?? 'Lampiran';
        $title = Str::limit('['.$task->code.'] '.Str::before($label, ' /').' - '.($a->name ?: $task->title), 250, '');
        $keyword = Str::lower($task->code).'-'.Str::lower(Str::random(3));

        try {
            try {
                $link = $sl->create($asli, $keyword, $title);
            } catch (\App\Exceptions\ShortlinkException $e) {
                if (! in_array($e->errorCode, ['keyword_taken', 'invalid_keyword', 'keyword_reserved'], true) && $e->status !== 409) {
                    throw $e;
                }
                $link = $sl->create($asli, null, $title); // 1x ulang: keyword acak dari s.bps.go.id
            }
            $a->update(['url' => $link['short_url'] ?: $asli, 'short_url' => $link['short_url'] ?: null, 'sbps_link_id' => $link['id'],
                'shorten_status' => $link['short_url'] ? 'shortened' : 'failed', 'shorten_error' => $link['short_url'] ? null : 'Respons tanpa shortlink.']);
            if ($link['id']) {
                Shortlink::updateOrCreate(['sbps_link_id' => $link['id']], [
                    'keyword' => $link['keyword'], 'short_url' => $link['short_url'], 'target_url' => $asli, 'title' => $title,
                    'user_id' => $user->id, 'task_id' => $task->id, 'task_attachment_id' => $a->id, 'sumber' => 'lampiran',
                ]);
            }
        } catch (\App\Exceptions\ShortlinkException $e) {
            report($e);
            $a->update(['url' => $asli, 'shorten_status' => 'failed', 'shorten_error' => Str::limit(ShortlinkClient::pesan($e), 250, '')]);
        }

        return $a;
    }

    /** Output tugas mandiri yang belum disetujui → otomatis masuk "Menunggu verifikasi". */
    private function afterOutput(Task $task, string $category, User $user): void
    {
        if ($category === 'output' && $task->status === 'pengajuan') {
            app(TaskService::class)->autoReviewSubmission($task->fresh(), $user);
        }
    }

    public function delete(TaskAttachment $attachment): void
    {
        if ($attachment->local_path) {
            Storage::disk('local')->delete($attachment->local_path);
        }
        if ($attachment->drive_file_id && $this->drive->enabled()) {
            try {
                $this->drive->delete($attachment->drive_file_id);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $attachment->delete();
    }
}
