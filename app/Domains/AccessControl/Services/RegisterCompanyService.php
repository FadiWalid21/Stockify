<?php

namespace App\Domains\Company\Services;

use App\Domains\AccessControl\Services\DefaultRoleProvisioner;
use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Company\Contracts\TenantContextInterface;
use App\Domains\Company\Models\Company;
use App\Domains\User\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterCompanyService
{
    public function __construct(
        private readonly DefaultRoleProvisioner $roleProvisioner,
        private readonly TenantContextInterface $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function register(
        array $companyData,
        array $userData,
    ): User {
        return DB::transaction(function () use (
            $companyData,
            $userData,
        ) {
            $company = Company::create($companyData);

            $this->tenantContext->setCompanyId($company->id);

            try {
                // Create the first user of the company.
                $user = $company->users()->create($userData);

                // Provision default roles and permissions.
                $this->roleProvisioner->provision($company);

                // Find the newly created Owner role.
                $ownerRole = $company->roles()
                    ->where('key', 'owner')
                    ->firstOrFail();

                // Assign the Owner role.
                $user->roles()->attach($ownerRole->id, [
                    'company_id' => $company->id,
                ]);

                // Record company registration.
                $this->auditLogger->log(
                    AuditEvent::CREATED->value,
                    AuditModule::COMPANIES->value,
                    'Company registered.',
                    [
                        'subject_type' => Company::class,
                        'subject_id' => $company->id,
                        'subject_label' => $company->name,
                        'new_values' => [
                            'name' => $company->name,
                            'email' => $company->email,
                            'phone' => $company->phone,
                        ],
                    ],
                    $user,
                );

                // Record initial Owner account creation.
                $this->auditLogger->log(
                    AuditEvent::CREATED->value,
                    AuditModule::USERS->value,
                    'Initial company owner account created.',
                    [
                        'subject_type' => User::class,
                        'subject_id' => $user->id,
                        'subject_label' => $user->name,
                        'new_values' => [
                            'name' => $user->name,
                            'email' => $user->email,
                            'role' => 'owner',
                        ],
                    ],
                    $user,
                );

                return $user;
            } finally {
                $this->tenantContext->clearCompanyId();
            }
        });
    }
}