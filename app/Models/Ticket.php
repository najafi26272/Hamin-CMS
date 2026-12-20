<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUSES = [
        'open' => 'باز',
        'pending' => 'در حال بررسی',
        'answered' => 'پاسخ داده شده',
        'closed' => 'بسته شده',
    ];

    public const STATUS_BADGES = [
        'open' => 'ticket-tag ticket-status-open',
        'pending' => 'ticket-tag ticket-status-pending',
        'answered' => 'ticket-tag ticket-status-answered',
        'closed' => 'ticket-tag ticket-status-closed',
    ];

    public const PRIORITIES = [
        'low' => 'کم',
        'normal' => 'معمولی',
        'high' => 'زیاد',
        'urgent' => 'فوری',
    ];

    public const PRIORITY_BADGES = [
        'low' => 'ticket-tag ticket-priority-low',
        'normal' => 'ticket-tag ticket-priority-normal',
        'high' => 'ticket-tag ticket-priority-high',
        'urgent' => 'ticket-tag ticket-priority-urgent',
    ];

    public const ALLOWED_ATTACHMENT_MIMES = 'jpg,jpeg,png,webp,pdf,zip,doc,docx,txt';

    public const MAX_ATTACHMENTS = 5;

    public const MAX_ATTACHMENT_KB = 5120;

    protected $fillable = [
        'ticket_number',
        'user_id',
        'department_id',
        'subject',
        'status',
        'priority',
        'last_reply_at',
        'last_reply_by',
        'closed_at',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'last_reply_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket): void {
            if (! $ticket->ticket_number) {
                $ticket->ticket_number = self::generateNumber();
            }

            if (! $ticket->last_reply_at) {
                $ticket->last_reply_at = now();
            }
        });

        static::forceDeleting(function (Ticket $ticket): void {
            $ticket->messages()->with('attachments')->get()->each->delete();
        });
    }

    public static function generateNumber(): string
    {
        do {
            $number = 'TK-'.random_int(100000, 999999);
        } while (static::withTrashed()->where('ticket_number', $number)->exists());

        return $number;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(TicketDepartment::class, 'department_id');
    }

    public function lastReplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_reply_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function publicMessages(): HasMany
    {
        return $this->messages()->where('is_internal', false);
    }

    public function latestStaffReply(): HasOne
    {
        return $this->hasOne(TicketMessage::class)
            ->where('is_staff', true)
            ->where('is_internal', false)
            ->latestOfMany('id');
    }

    public function attachments(): HasManyThrough
    {
        return $this->hasManyThrough(TicketAttachment::class, TicketMessage::class);
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClass(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'bg-secondary';
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function priorityBadgeClass(): string
    {
        return self::PRIORITY_BADGES[$this->priority] ?? 'bg-secondary';
    }
}
