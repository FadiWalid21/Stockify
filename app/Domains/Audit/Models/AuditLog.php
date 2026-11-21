<?php

namespace App\Domains\Audit\Models;

use App\Domains\Company\Models\TenantModel;
use App\Domains\User\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends TenantModel
{
    protected $fillable = [
        'user_id',
        'actor_name',
        'actor_email',
        'event',
        'module',
        'description',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'metadata',
        'ip_address',
        'user_agent',
        'request_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected static function booted(): void
    {
        parent::booted();

        static::updating(function () {
            throw new \LogicException(
                'Audit logs cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new \LogicException(
                'Audit logs cannot be deleted.'
            );
        });
    }
}