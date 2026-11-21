<?php

namespace App\Domains\Audit\Models;

use App\Domains\Company\Models\TenantModel;
use App\Domains\User\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends TenantModel
{
    protected $fillable = [
        'user_id',
        'actor_name',
        'event',
        'module',
        'description',
        'subject_type',
        'subject_id',
        'subject_label',
        'metadata',
        'audit_log_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function auditLog(): BelongsTo
    {
        return $this->belongsTo(AuditLog::class);
    }

    protected static function booted(): void
    {
        parent::booted();

        static::updating(function () {
            throw new \LogicException(
                'Activity logs cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new \LogicException(
                'Activity logs cannot be deleted.'
            );
        });
    }
}