<?php

namespace App\Domains\Purchase\Services;

use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Purchase\Models\PurchaseOrder;
use App\Domains\User\Models\User;
use App\Domains\Product\Models\Product;
use App\Domains\Purchase\Enums\PurchaseOrderStatus;
use App\Domains\Supplier\Models\Supplier;
use App\Domains\Warehouse\Models\Warehouse;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;

class PurchaseOrderService
{
    public function __construct(
        protected PurchaseOrderNumberGenerator $numberGenerator,
        protected InventoryService $inventoryService,
        protected AuditLogger $auditLogger,
    ) {}

    public function createDraft(
        User $user,
        array $data,
    ): PurchaseOrder {
        return DB::transaction(function () use ($user, $data) {
            $supplier = Supplier::query()
                ->lockForUpdate()
                ->findOrFail($data['supplier_id']);

            if (! $supplier->is_active) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'The selected supplier is inactive.',
                ]);
            }

            $warehouse = Warehouse::query()
                ->lockForUpdate()
                ->findOrFail($data['warehouse_id']);

            if (! $warehouse->is_active) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'The selected warehouse is inactive.',
                ]);
            }

            $items = collect($data['items']);

            if ($items->pluck('product_id')->unique()->count() !== $items->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Each product can only appear once in a purchase order.',
                ]);
            }

            foreach ($items as $item) {
                $product = Product::query()
                    ->lockForUpdate()
                    ->findOrFail($item['product_id']);

                if (! $product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => "Product {$product->name} is inactive.",
                    ]);
                }
            }

            $purchaseOrder = PurchaseOrder::create([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'user_id' => $user->id,
                'order_number' => $this->numberGenerator->generate($user->company_id),
                'status' => 'draft',
                'order_date' => $data['order_date'],
                'expected_at' => $data['expected_at'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($items as $item) {
                $purchaseOrder->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                ]);
            }

            $this->auditLogger->log(
                AuditEvent::CREATED->value,
                AuditModule::PURCHASE_ORDERS->value,
                "Purchase order {$purchaseOrder->order_number} was created.",
                [
                    'subject_type' => PurchaseOrder::class,
                    'subject_id' => $purchaseOrder->id,
                    'subject_label' => $purchaseOrder->order_number,
                    'new_values' => [
                        'status' => 'draft',
                        'supplier_id' => $supplier->id,
                        'warehouse_id' => $warehouse->id,
                        'item_count' => $items->count(),
                    ],
                    'metadata' => [
                        'order_number' => $purchaseOrder->order_number,
                    ],
                ],
            );

            return $purchaseOrder->load([
                'supplier',
                'warehouse',
                'creator',
                'items.product',
            ]);
        }, attempts: 3);
    }

    
    public function approve(
        User $user,
        int $purchaseOrderId,
    ): PurchaseOrder {
        return DB::transaction(function () use ($user, $purchaseOrderId) {
            $purchaseOrder = PurchaseOrder::query()
                ->lockForUpdate()
                ->findOrFail($purchaseOrderId);

            if ($purchaseOrder->status !== PurchaseOrderStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft purchase orders can be approved.',
                ]);
            }

            $previousStatus = $purchaseOrder->status->value
                ?? $purchaseOrder->status;

            $purchaseOrder->update([
                'status' => PurchaseOrderStatus::APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            $this->auditLogger->log(
                AuditEvent::APPROVED->value,
                AuditModule::PURCHASE_ORDERS->value,
                "Purchase order {$purchaseOrder->order_number} was approved.",
                [
                    'subject_type' => PurchaseOrder::class,
                    'subject_id' => $purchaseOrder->id,
                    'subject_label' => $purchaseOrder->order_number,
                    'old_values' => [
                        'status' => $previousStatus,
                    ],
                    'new_values' => [
                        'status' => PurchaseOrderStatus::APPROVED->value,
                        'approved_by' => $user->id,
                    ],
                ],
            );

            return $purchaseOrder->load([
                'supplier',
                'warehouse',
                'creator',
                'approver',
                'items.product',
            ]);
        }, attempts: 3);
    }

    
    public function cancel(
        User $user,
        int $purchaseOrderId,
    ): PurchaseOrder {
        return DB::transaction(function () use ($user, $purchaseOrderId) {
            $purchaseOrder = PurchaseOrder::query()
                ->lockForUpdate()
                ->findOrFail($purchaseOrderId);

            if (! in_array($purchaseOrder->status, [
                PurchaseOrderStatus::DRAFT,
                PurchaseOrderStatus::APPROVED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or approved purchase orders can be cancelled.',
                ]);
            }

            $previousStatus = $purchaseOrder->status->value
                ?? $purchaseOrder->status;

            $purchaseOrder->update([
                'status' => PurchaseOrderStatus::CANCELLED,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
            ]);

            $this->auditLogger->log(
                AuditEvent::CANCELLED->value,
                AuditModule::PURCHASE_ORDERS->value,
                "Purchase order {$purchaseOrder->order_number} was cancelled.",
                [
                    'subject_type' => PurchaseOrder::class,
                    'subject_id' => $purchaseOrder->id,
                    'subject_label' => $purchaseOrder->order_number,
                    'old_values' => [
                        'status' => $previousStatus,
                    ],
                    'new_values' => [
                        'status' => PurchaseOrderStatus::CANCELLED->value,
                        'cancelled_by' => $user->id,
                    ],
                ],
            );

            return $purchaseOrder->load([
                'supplier',
                'warehouse',
                'creator',
                'canceller',
                'items.product',
            ]);
        }, attempts: 3);
    }

    
    public function receive(
        User $user,
        int $purchaseOrderId,
        array $data,
    ): PurchaseOrder {
        return DB::transaction(function () use ($user, $purchaseOrderId, $data) {
            $purchaseOrder = PurchaseOrder::query()
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($purchaseOrderId);

            if (! in_array($purchaseOrder->status, [
                PurchaseOrderStatus::APPROVED,
                PurchaseOrderStatus::PARTIALLY_RECEIVED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only approved or partially received purchase orders can receive goods.',
                ]);
            }

            $previousStatus = $purchaseOrder->status instanceof PurchaseOrderStatus
                ? $purchaseOrder->status->value
                : (string) $purchaseOrder->status;

            $receivedItems = collect($data['items']);

            if ($receivedItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'At least one item must be received.',
                ]);
            }

            if (
                $receivedItems->pluck('purchase_order_item_id')->unique()->count()
                !== $receivedItems->count()
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Each purchase order item can only appear once per receipt.',
                ]);
            }

            $orderItems = $purchaseOrder->items->keyBy('id');

            // Validate every item before changing inventory.
            foreach ($receivedItems as $receivedItem) {
                $orderItem = $orderItems->get(
                    $receivedItem['purchase_order_item_id']
                );

                if (! $orderItem) {
                    throw ValidationException::withMessages([
                        'items' => 'One or more items do not belong to this purchase order.',
                    ]);
                }

                $previouslyReceived = (float) $orderItem->receiptItems()
                    ->sum('quantity_received');

                $remainingQuantity = (float) $orderItem->quantity
                    - $previouslyReceived;

                $quantityToReceive = (float) $receivedItem['quantity_received'];

                if (
                    $quantityToReceive <= 0 ||
                    round($quantityToReceive, 4) > round($remainingQuantity, 4)
                ) {
                    throw ValidationException::withMessages([
                        'items' => "Received quantity for product {$orderItem->product_id} must be greater than zero and cannot exceed the remaining quantity of {$remainingQuantity}.",
                    ]);
                }
            }

            $receipt = $purchaseOrder->receipts()->create([
                'user_id' => $user->id,
                'received_at' => now(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            // Create receipt lines and add received quantities to inventory.
            foreach ($receivedItems as $receivedItem) {
                $orderItem = $orderItems->get(
                    $receivedItem['purchase_order_item_id']
                );

                $quantity = $receivedItem['quantity_received'];

                $receipt->items()->create([
                    'purchase_order_id' => $purchaseOrder->id,
                    'purchase_order_item_id' => $orderItem->id,
                    'quantity_received' => $quantity,
                ]);

                $this->inventoryService->stockIn(
                    $user,
                    $orderItem->product_id,
                    $purchaseOrder->warehouse_id,
                    $quantity,
                    $purchaseOrder->order_number . ' / Receipt ' . $receipt->id,
                    'Goods received against purchase order ' . $purchaseOrder->order_number,
                );
            }

            // Determine whether all ordered quantities have been received.
            $allItemsReceived = $purchaseOrder->items->every(function ($orderItem) {
                $receivedQuantity = (float) $orderItem->receiptItems()
                    ->sum('quantity_received');

                return round($receivedQuantity, 4)
                    >= round((float) $orderItem->quantity, 4);
            });

            $newStatus = $allItemsReceived
                ? PurchaseOrderStatus::RECEIVED
                : PurchaseOrderStatus::PARTIALLY_RECEIVED;

            $purchaseOrder->update([
                'status' => $newStatus,
            ]);

            $this->auditLogger->log(
                AuditEvent::RECEIVED->value,
                AuditModule::PURCHASE_ORDERS->value,
                "Goods were received against purchase order {$purchaseOrder->order_number}.",
                [
                    'subject_type' => PurchaseOrder::class,
                    'subject_id' => $purchaseOrder->id,
                    'subject_label' => $purchaseOrder->order_number,
                    'old_values' => [
                        'status' => $previousStatus,
                    ],
                    'new_values' => [
                        'status' => $newStatus->value,
                    ],
                    'metadata' => [
                        'receipt_id' => $receipt->id,
                        'reference' => $receipt->reference,
                        'received_item_count' => $receivedItems->count(),
                        'total_quantity_received' => (string) $receivedItems->sum(
                            'quantity_received'
                        ),
                    ],
                ],
            );

            return $purchaseOrder->fresh()->load([
                'supplier',
                'warehouse',
                'creator',
                'approver',
                'items.product',
                'receipts.user',
                'receipts.items.purchaseOrderItem.product',
            ]);
        }, attempts: 3);
    }

    
    public function updateDraft(
        int $purchaseOrderId,
        array $data,
    ): PurchaseOrder {
        return DB::transaction(function () use ($purchaseOrderId, $data) {
            $purchaseOrder = PurchaseOrder::query()
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($purchaseOrderId);

            if ($purchaseOrder->status !== PurchaseOrderStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft purchase orders can be updated.',
                ]);
            }

            $oldValues = [
                'supplier_id' => $purchaseOrder->supplier_id,
                'warehouse_id' => $purchaseOrder->warehouse_id,
                'order_date' => $purchaseOrder->order_date?->toDateString(),
                'expected_at' => $purchaseOrder->expected_at?->toDateString(),
                'item_count' => $purchaseOrder->items->count(),
            ];

            $updateData = [];

            if (isset($data['supplier_id'])) {
                $supplier = Supplier::query()->findOrFail($data['supplier_id']);
                $updateData['supplier_id'] = $supplier->id;
            }

            if (isset($data['warehouse_id'])) {
                $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
                $updateData['warehouse_id'] = $warehouse->id;
            }

            if (array_key_exists('order_date', $data)) {
                $updateData['order_date'] = $data['order_date'];
            }

            if (array_key_exists('expected_at', $data)) {
                $updateData['expected_at'] = $data['expected_at'];
            }

            if (array_key_exists('notes', $data)) {
                $updateData['notes'] = $data['notes'];
            }

            if (array_key_exists('items', $data)) {
                if (empty($data['items'])) {
                    throw ValidationException::withMessages([
                        'items' => 'A purchase order must contain at least one item.',
                    ]);
                }

                $productIds = collect($data['items'])
                    ->pluck('product_id')
                    ->unique()
                    ->values();

                $products = Product::query()
                    ->whereIn('id', $productIds)
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $productIds->count()) {
                    throw ValidationException::withMessages([
                        'items' => 'One or more selected products are invalid.',
                    ]);
                }

                $purchaseOrder->items()->delete();

                foreach ($data['items'] as $item) {
                    $purchaseOrder->items()->create([
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                        'unit_cost' => $item['unit_cost'],
                    ]);
                }
            }

            if ($updateData !== []) {
                $purchaseOrder->update($updateData);
            }

            $purchaseOrder->refresh()->load('items');

            $newValues = [
                'supplier_id' => $purchaseOrder->supplier_id,
                'warehouse_id' => $purchaseOrder->warehouse_id,
                'order_date' => $purchaseOrder->order_date?->toDateString(),
                'expected_at' => $purchaseOrder->expected_at?->toDateString(),
                'item_count' => $purchaseOrder->items->count(),
            ];

            if ($oldValues !== $newValues) {
                $this->auditLogger->log(
                    AuditEvent::UPDATED->value,
                    AuditModule::PURCHASE_ORDERS->value,
                    "Draft purchase order {$purchaseOrder->order_number} was updated.",
                    [
                        'subject_type' => PurchaseOrder::class,
                        'subject_id' => $purchaseOrder->id,
                        'subject_label' => $purchaseOrder->order_number,
                        'old_values' => $oldValues,
                        'new_values' => $newValues,
                    ],
                );
            }

            return $purchaseOrder->fresh()->load([
                'supplier',
                'warehouse',
                'creator',
                'items.product',
            ]);
        }, attempts: 3);
    }

    public function getPurchaseOrders(array $filters = [])
    {
        $query = PurchaseOrder::query()
            ->with([
                'supplier',
                'warehouse',
                'creator',
                'items.product',
            ]);

        QueryFilter::apply(
            $query,
            $filters,
            searchableFields: ['order_number', 'notes'],
            filterableFields: [
                'status',
                'supplier_id',
                'warehouse_id',
            ],
            sortableFields: [
                'order_number',
                'order_date',
                'expected_at',
                'created_at',
            ],
        );

        return $query
            ->latest()
            ->paginate(Pagination::perPage(
                isset($filters['per_page'])
                    ? (int) $filters['per_page']
                    : null
            ))
            ->withQueryString();
    }

    public function show(int $purchaseOrderId): PurchaseOrder
    {
        return PurchaseOrder::query()
            ->with([
                'supplier',
                'warehouse',
                'creator',
                'approver',
                'canceller',
                'items.product',
                'receipts.user',
                'receipts.items.purchaseOrderItem.product',
            ])
            ->findOrFail($purchaseOrderId);
    }
}