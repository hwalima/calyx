<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use HasFactory, SoftDeletes;

    public const PRIORITY_LOW = 1;
    public const PRIORITY_NORMAL = 2;
    public const PRIORITY_HIGH = 3;
    public const PRIORITY_URGENT = 4;

    protected $casts = [
        'last_activity_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function attachments()
    {
        return $this->hasMany(FileManager::class, 'origin_id', 'id')->where('origin_type', 'App\Models\Ticket');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(TicketTopic::class, 'topic_id', 'id')->withTrashed()->select('id', 'name', 'owner_user_id', 'status');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class, 'ticket_id', 'id');
    }

    public function property()
    {
        return $this->belongsTo(Property::class, 'property_id', 'id')->withTrashed();
    }

    public function unit()
    {
        return $this->belongsTo(PropertyUnit::class, 'unit_id', 'id')->withTrashed();
    }

    /** Status => [label, tone] where tone is one of the cx-tk-pill colour modifiers. */
    public static function statuses(): array
    {
        return [
            TICKET_STATUS_OPEN => [__('Open'), 'amber'],
            TICKET_STATUS_REOPEN => [__('Reopened'), 'red'],
            TICKET_STATUS_INPROGRESS => [__('In progress'), 'blue'],
            TICKET_STATUS_RESOLVED => [__('Resolved'), 'green'],
            TICKET_STATUS_CLOSE => [__('Closed'), 'grey'],
        ];
    }

    public static function priorities(): array
    {
        return [
            self::PRIORITY_LOW => [__('Low'), 'grey'],
            self::PRIORITY_NORMAL => [__('Normal'), 'blue'],
            self::PRIORITY_HIGH => [__('High'), 'amber'],
            self::PRIORITY_URGENT => [__('Urgent'), 'red'],
        ];
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->status][0] ?? __('Open');
    }

    public function statusTone(): string
    {
        return self::statuses()[$this->status][1] ?? 'amber';
    }

    public function priorityLabel(): string
    {
        return self::priorities()[$this->priority ?: self::PRIORITY_NORMAL][0];
    }

    public function priorityTone(): string
    {
        return self::priorities()[$this->priority ?: self::PRIORITY_NORMAL][1];
    }

    /** "#12" instead of the stored zero-padded "00000012". */
    public function number(): string
    {
        return '#' . (ltrim((string) $this->ticket_no, '0') ?: $this->id);
    }

    public function isActive(): bool
    {
        return in_array((int) $this->status, [TICKET_STATUS_OPEN, TICKET_STATUS_REOPEN, TICKET_STATUS_INPROGRESS], true);
    }

    /** The tenant spoke last (or nobody has answered yet) and the ticket is still active. */
    public function awaitingLandlord(): bool
    {
        return $this->isActive() && (!$this->last_reply_user_id || (int) $this->last_reply_user_id === (int) $this->user_id);
    }

    protected static function boot()
    {
        parent::boot();
        self::creating(function ($model) {
            // ticket_no is unique and NOT NULL; give it a temporary value until the id is known.
            $model->ticket_no = $model->ticket_no ?: 'tmp-' . uniqid('', true);
            $model->last_activity_at = $model->last_activity_at ?: now();
        });
        self::created(function ($model) {
            $model->ticket_no = sprintf("%'.08d", $model->id);
            $model->saveQuietly();
        });
    }
}
