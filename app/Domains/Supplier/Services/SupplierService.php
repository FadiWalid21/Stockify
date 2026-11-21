<?php

namespace App\Domains\Supplier\Services;

use App\Domains\Supplier\Models\Supplier;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class SupplierService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}
    public function getSuppliers(array $params = []): LengthAwarePaginator
    {
        $query = Supplier::query();

        $query = QueryFilter::apply(
            $query,
            $params,
            searchableFields: ['name', 'email', 'phone', 'tax_number', 'contact_person'],
            filterableFields: [],
            sortableFields: ['name', 'email', 'created_at'],
        );

        $status = $params['status'] ?? 'active';

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if (empty($params['sort_by'])) {
            $query->latest();
        }

        return $query->paginate(
            Pagination::perPage(isset($params['per_page']) ? (int) $params['per_page'] : null)
        );
    }

    public function createSupplier(array $data): Supplier
    {
        $supplier = Supplier::query()->create($data);

        $this->auditLogger->log(
            AuditEvent::CREATED->value,
            AuditModule::SUPPLIERS->value,
            "Created supplier {$supplier->name}.",
            [
                'subject_type' => Supplier::class,
                'subject_id' => $supplier->id,
                'subject_label' => $supplier->name,
                'new_values' => [
                    'name' => $supplier->name,
                    'email' => $supplier->email,
                    'phone' => $supplier->phone,
                    'tax_number' => $supplier->tax_number,
                    'contact_person' => $supplier->contact_person,
                    'is_active' => $supplier->is_active,
                ],
            ],
        );

        return $supplier;
    }

    public function updateSupplier(Supplier $supplier, array $data): Supplier
    {
        $oldValues = [
            'name' => $supplier->name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'tax_number' => $supplier->tax_number,
            'contact_person' => $supplier->contact_person,
            'is_active' => $supplier->is_active,
        ];

        $supplier->update($data);
        $supplier->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::SUPPLIERS->value,
            "Updated supplier {$supplier->name}.",
            [
                'subject_type' => Supplier::class,
                'subject_id' => $supplier->id,
                'subject_label' => $supplier->name,
                'old_values' => $oldValues,
                'new_values' => [
                    'name' => $supplier->name,
                    'email' => $supplier->email,
                    'phone' => $supplier->phone,
                    'tax_number' => $supplier->tax_number,
                    'contact_person' => $supplier->contact_person,
                    'is_active' => $supplier->is_active,
                ],
            ],
        );

        return $supplier;
    }

    public function deleteSupplier(Supplier $supplier): void
    {
        $oldValues = [
            'name' => $supplier->name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'tax_number' => $supplier->tax_number,
            'contact_person' => $supplier->contact_person,
            'is_active' => $supplier->is_active,
        ];

        $supplierId = $supplier->id;
        $supplierName = $supplier->name;

        DB::transaction(function () use (
            $supplier,
            $supplierId,
            $supplierName,
            $oldValues,
        ) {
            $supplier->delete();

            $this->auditLogger->log(
                AuditEvent::DELETED->value,
                AuditModule::SUPPLIERS->value,
                "Deleted supplier {$supplierName}.",
                [
                    'subject_type' => Supplier::class,
                    'subject_id' => $supplierId,
                    'subject_label' => $supplierName,
                    'old_values' => $oldValues,
                ],
            );
        });
    }

    public function activateSupplier(Supplier $supplier): Supplier
    {
        if ($supplier->is_active) {
            return $supplier;
        }

        $supplier->update([
            'is_active' => true,
        ]);

        $supplier->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::SUPPLIERS->value,
            "Activated supplier {$supplier->name}.",
            [
                'subject_type' => Supplier::class,
                'subject_id' => $supplier->id,
                'subject_label' => $supplier->name,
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

        return $supplier;
    }

    public function deactivateSupplier(Supplier $supplier): Supplier
    {
        if (! $supplier->is_active) {
            return $supplier;
        }

        $supplier->update([
            'is_active' => false,
        ]);

        $supplier->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::SUPPLIERS->value,
            "Deactivated supplier {$supplier->name}.",
            [
                'subject_type' => Supplier::class,
                'subject_id' => $supplier->id,
                'subject_label' => $supplier->name,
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

        return $supplier;
    }
}
