<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class TicketMessage extends Model
{
    protected $fillable = [
        'ticket_id',
        'user_id',
        'body',
        'is_staff',
        'is_internal',
    ];

    protected function casts(): array
    {
        return [
            'is_staff' => 'boolean',
            'is_internal' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (TicketMessage $message): void {
            $message->attachments->each(function (TicketAttachment $attachment): void {
                Storage::disk($attachment->disk)->delete($attachment->path);
            });
        });
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function storeAttachments(array $files): void
    {
        foreach ($files as $file) {
            if (! $file) {
                continue;
            }

            $path = $file->store('tickets/'.$this->ticket_id, 'local');

            $this->attachments()->create([
                'disk' => 'local',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }
    }
}
