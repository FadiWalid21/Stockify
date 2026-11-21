<?php

namespace App\Domains\Customer\Services;

use App\Domains\Customer\Models\Customer;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getCustomers(array $filters = []): LengthAwarePaginator
    {
        $query = Customer::query();

        $query = QueryFilter::apply(
            $query,
            $filters,
            ['name', 'email', 'phone', 'tax_number', 'contact_person'],
            [],
            ['name', 'email', 'created_at'],
        );

        $status = $filters['status'] ?? 'active';

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if (! isset($filters['sort_by'])) {
            $query->latest();
        }

        return $query->paginate(
            Pagination::perPage($filters['per_page'] ?? null)
        );
    }

    public function create(array $data): Customer
    {
        $customer = Customer::query()->create($data);

        $this->auditLogger->log(
            AuditEvent::CREATED->value,
            AuditModule::CUSTOMERS->value,
            "Created customer {$customer->name}.",
            [
                'subject_type' => Customer::class,
                'subject_id' => $customer->id,
                'subject_label' => $customer->name,
                'new_values' => [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'tax_number' => $customer->tax_number,
                    'contact_person' => $customer->contact_person,
                    'is_active' => $customer->is_active,
                ],
            ],
        );

        return $customer;
    }

    public function show(int $customerId): Customer
    {
        return Customer::query()->findOrFail($customerId);
    }

    public function update(int $customerId, array $data): Customer
    {
        $customer = Customer::query()->findOrFail($customerId);

        $oldValues = [
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'tax_number' => $customer->tax_number,
            'contact_person' => $customer->contact_person,
            'is_active' => $customer->is_active,
        ];

        $customer->update($data);
        $customer->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::CUSTOMERS->value,
            "Updated customer {$customer->name}.",
            [
                'subject_type' => Customer::class,
                'subject_id' => $customer->id,
                'subject_label' => $customer->name,
                'old_values' => $oldValues,
                'new_values' => [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'tax_number' => $customer->tax_number,
                    'contact_person' => $customer->contact_person,
                    'is_active' => $customer->is_active,
                ],
            ],
        );

        return $customer;
    }

    public function delete(int $customerId): void
    {
        $customer = Customer::query()->findOrFail($customerId);

        $oldValues = [
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'tax_number' => $customer->tax_number,
            'contact_person' => $customer->contact_person,
            'is_active' => $customer->is_active,
        ];

        $customerId = $customer->id;
        $customerName = $customer->name;

        DB::transaction(function () use (
            $customer,
            $customerId,
            $customerName,
            $oldValues,
        ) {
            $customer->delete();

            $this->auditLogger->log(
                AuditEvent::DELETED->value,
                AuditModule::CUSTOMERS->value,
                "Deleted customer {$customerName}.",
                [
                    'subject_type' => Customer::class,
                    'subject_id' => $customerId,
                    'subject_label' => $customerName,
                    'old_values' => $oldValues,
                ],
            );
        });
    }

    public function activate(int $customerId): Customer
    {
        $customer = Customer::query()->findOrFail($customerId);

        if ($customer->is_active) {
            return $customer;
        }

        $customer->update([
            'is_active' => true,
        ]);

        $customer->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::CUSTOMERS->value,
            "Activated customer {$customer->name}.",
            [
                'subject_type' => Customer::class,
                'subject_id' => $customer->id,
                'subject_label' => $customer->name,
                'old_values' => [
                    'is_active' => false,
                ],
                'new_values' => [
                    'is_active' => true,
                ],
                'metadata' => [
                    'action' => 'activated',
                ],
            ],
        );

        return $customer;
    }

    public function deactivate(int $customerId): Customer
    {
        $customer = Customer::query()->findOrFail($customerId);

        if (! $customer->is_active) {
            return $customer;
        }

        $customer->update([
            'is_active' => false,
        ]);

        $customer->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::CUSTOMERS->value,
            "Deactivated customer {$customer->name}.",
            [
                'subject_type' => Customer::class,
                'subject_id' => $customer->id,
                'subject_label' => $customer->name,
                'old_values' => [
                    'is_active' => true,
                ],
                'new_values' => [
                    'is_active' => false,
                ],
                'metadata' => [
                    'action' => 'deactivated',
                ],
            ],
        );

        return $customer;
    }
}