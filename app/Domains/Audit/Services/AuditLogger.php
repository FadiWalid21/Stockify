<?php

namespace App\Domains\Audit\Services;

use App\Domains\Audit\Models\ActivityLog;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\User\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditLogger
{
    /**
     * Sensitive field names that must never be stored in audit payloads.
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
        'access_token',
        'refresh_token',
        'remember_token',
        'secret',
        'client_secret',
        'authorization',
        'api_key',
        'access_key',
        'private_key',
        'card_number',
        'cardholder',
        'cvv',
        'cvc',
        'security_code',
        'bank_account',
        'account_number',
        'iban',
    ];

    public function log(
        string $event,
        string $module,
        string $description,
        array $context = [],
        ?User $actor = null,
    ): AuditLog {
        return DB::transaction(function () use (
            $event,
            $module,
            $description,
            $context,
            $actor,
        ) {
            // Explicit actor takes priority over authenticated user.
            $authenticatedUser = Auth::user();

            $actor = $actor ?? (
                $authenticatedUser instanceof User
                    ? $authenticatedUser
                    : null
            );

            $request = app()->bound('request')
                ? request()
                : null;

            // Reuse request ID across audit events in the same request.
            $requestId = $request?->attributes->get(
                'audit_request_id'
            );

            if (! $requestId) {
                $providedRequestId = $request?->header(
                    'X-Request-ID'
                );

                $requestId = is_string($providedRequestId)
                    && Str::isUuid($providedRequestId)
                        ? $providedRequestId
                        : (string) Str::uuid();

                $request?->attributes->set(
                    'audit_request_id',
                    $requestId
                );
            }

            $description = $this->sanitizeText($description);

            $subjectLabel = $this->sanitizeText(
                $context['subject_label'] ?? null
            );

            $metadata = $this->sanitize(
                $context['metadata'] ?? null
            );

            $auditLog = AuditLog::create([
                'user_id' => $actor?->id,
                'actor_name' => $actor?->name,
                'actor_email' => $actor?->email,
                'event' => $event,
                'module' => $module,
                'description' => $description,
                'subject_type' => $context['subject_type'] ?? null,
                'subject_id' => $context['subject_id'] ?? null,
                'old_values' => $this->sanitize(
                    $context['old_values'] ?? null
                ),
                'new_values' => $this->sanitize(
                    $context['new_values'] ?? null
                ),
                'metadata' => $metadata,
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
                'request_id' => $requestId,
                'occurred_at' => now(),
            ]);

            ActivityLog::create([
                'user_id' => $actor?->id,
                'actor_name' => $actor?->name,
                'event' => $event,
                'module' => $module,
                'description' => $description,
                'subject_type' => $context['subject_type'] ?? null,
                'subject_id' => $context['subject_id'] ?? null,
                'subject_label' => $subjectLabel,
                'metadata' => $metadata,
                'audit_log_id' => $auditLog->id,
                'occurred_at' => $auditLog->occurred_at,
            ]);

            return $auditLog;
        });
    }

    /**
     * Recursively sanitize structured audit data.
     */
    private function sanitize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $sanitized = [];

        foreach ($value as $key => $item) {
            $normalizedKey = strtolower(
                str_replace(
                    ['-', ' ', '.'],
                    '_',
                    (string) $key
                )
            );

            if ($this->isSensitiveKey($normalizedKey)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = $this->sanitize($item);
        }

        return $sanitized;
    }

    /**
     * Determine whether a field contains sensitive information.
     */
    private function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
            if (
                $key === $sensitiveKey
                || Str::contains($key, $sensitiveKey)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sanitize free-text audit descriptions and subject labels.
     */
    private function sanitizeText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $patterns = [
            '/\bBearer\s+[A-Za-z0-9._~+\/=-]+/i',
            '/\b(password|passwd|secret|api[_-]?key|access[_-]?token|refresh[_-]?token)\s*[:=]\s*\S+/i',
        ];

        $replacements = [
            'Bearer [REDACTED]',
            '$1=[REDACTED]',
        ];

        return preg_replace(
            $patterns,
            $replacements,
            $value
        ) ?? $value;
    }
}