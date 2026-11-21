<?php

namespace App\Domains\Warehouse\Services;

use App\Domains\Warehouse\Models\Warehouse;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class WarehouseService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}
    public function getAll(array $params = []): LengthAwarePaginator
    {
        $query = Warehouse::query();

        $status = $params['status'] ?? 'active';

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        QueryFilter::apply(
            $query,
            $params,
            searchableFields: ['name', 'code', 'address'],
            sortableFields: ['name', 'code', 'created_at'],
        );

        if (! isset($params['sort_by'])) {
            $query->latest();
        }

        return $query->paginate(
            Pagination::perPage($params['per_page'] ?? null)
        );
    }

    public function create(array $data): Warehouse
    {
        $warehouse = Warehouse::create($data);

        $this->auditLogger->log(
            AuditEvent::CREATED->value,
            AuditModule::WAREHOUSES->value,
            "Created warehouse {$warehouse->name}.",
            [
                'subject_type' => Warehouse::class,
                'subject_id' => $warehouse->id,
                'subject_label' => $warehouse->name,
                'new_values' => [
                    'name' => $warehouse->name,
                    'code' => $warehouse->code,
                    'address' => $warehouse->address,
                    'is_active' => $warehouse->is_active,
                ],
            ],
        );

        return $warehouse;
    }

    public function update(Warehouse $warehouse, array $data): Warehouse
    {
        $oldValues = [
            'name' => $warehouse->name,
            'code' => $warehouse->code,
            'address' => $warehouse->address,
            'is_active' => $warehouse->is_active,
        ];

        $warehouse->update($data);
        $warehouse->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::WAREHOUSES->value,
            "Updated warehouse {$warehouse->name}.",
            [
                'subject_type' => Warehouse::class,
                'subject_id' => $warehouse->id,
                'subject_label' => $warehouse->name,
                'old_values' => $oldValues,
                'new_values' => [
                    'name' => $warehouse->name,
                    'code' => $warehouse->code,
                    'address' => $warehouse->address,
                    'is_active' => $warehouse->is_active,
                ],
            ],
        );

        return $warehouse;
    }

    public function deactivate(Warehouse $warehouse): Warehouse
    {
        $this->ensureCanDeactivate($warehouse);

        if (! $warehouse->is_active) {
            return $warehouse;
        }

        $warehouse->update([
            'is_active' => false,
        ]);

        $warehouse->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::WAREHOUSES->value,
            "Deactivated warehouse {$warehouse->name}.",
            [
                'subject_type' => Warehouse::class,
                'subject_id' => $warehouse->id,
                'subject_label' => $warehouse->name,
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

        return $warehouse;
    }

    public function activate(Warehouse $warehouse): Warehouse
    {
        if ($warehouse->is_active) {
            return $warehouse;
        }

        $warehouse->update([
            'is_active' => true,
        ]);

        $warehouse->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::WAREHOUSES->value,
            "Activated warehouse {$warehouse->name}.",
            [
                'subject_type' => Warehouse::class,
                'subject_id' => $warehouse->id,
                'subject_label' => $warehouse->name,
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

        return $warehouse;
    }

    public function delete(Warehouse $warehouse): void
    {
        if (
            $warehouse->inventoryBalances()->exists() ||
            $warehouse->stockMovements()->exists()
        ) {
            throw ValidationException::withMessages([
                'warehouse' => [
                    'This warehouse cannot be deleted because it has inventory records or stock movement history. Deactivate it instead.',
                ],
            ]);
        }

        $oldValues = [
            'name' => $warehouse->name,
            'code' => $warehouse->code,
            'address' => $warehouse->address,
            'is_active' => $warehouse->is_active,
        ];

        $warehouseId = $warehouse->id;
        $warehouseName = $warehouse->name;

        DB::transaction(function () use (
            $warehouse,
            $warehouseId,
            $warehouseName,
            $oldValues,
        ) {
            $warehouse->delete();

            $this->auditLogger->log(
                AuditEvent::DELETED->value,
                AuditModule::WAREHOUSES->value,
                "Deleted warehouse {$warehouseName}.",
                [
                    'subject_type' => Warehouse::class,
                    'subject_id' => $warehouseId,
                    'subject_label' => $warehouseName,
                    'old_values' => $oldValues,
                ],
            );
        });
    }

    private function ensureCanDeactivate(Warehouse $warehouse): void
    {
        // We'll add additional business rules here when implementing
        // warehouse transfers and inventory operations.
    }
}