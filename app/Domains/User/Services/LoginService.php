<?php

namespace App\Domains\User\Services;

use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Company\Contracts\TenantContextInterface;
use App\Domains\User\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly TenantContextInterface $tenantContext,
    ) {}

    public function login(array $credentials): array
    {
        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        // Unknown email addresses are deliberately not recorded
        // in tenant audit logs.
        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['No user found with this email address.'],
            ]);
        }

        // Record failed login attempts against the known user's company.
        if (! Hash::check($credentials['password'], $user->password)) {
            $this->tenantContext->setCompanyId($user->company_id);

            try {
                $this->auditLogger->log(
                    AuditEvent::FAILED_LOGIN->value,
                    AuditModule::AUTH->value,
                    'Failed login attempt.',
                    [
                        'subject_type' => User::class,
                        'subject_id' => $user->id,
                        'subject_label' => $user->name,
                    ],
                    $user,
                );
            } finally {
                $this->tenantContext->clearCompanyId();
            }

            throw ValidationException::withMessages([
                'password' => ['The password is incorrect.'],
            ]);
        }

        // Keep token creation and successful login auditing atomic.
        $this->tenantContext->setCompanyId($user->company_id);

        try {
            return DB::transaction(function () use ($user) {
                $this->auditLogger->log(
                    AuditEvent::LOGIN->value,
                    AuditModule::AUTH->value,
                    'User logged in successfully.',
                    [
                        'subject_type' => User::class,
                        'subject_id' => $user->id,
                        'subject_label' => $user->name,
                    ],
                    $user,
                );

                $token = $user->createToken('auth_token')->plainTextToken;

                return [
                    'user' => $user,
                    'token' => $token,
                ];
            });
        } finally {
            $this->tenantContext->clearCompanyId();
        }
    }
}