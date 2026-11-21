<?php

namespace App\Domains\Category\Services;

use App\Domains\Category\Models\Category;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use App\Domains\Audit\Enums\AuditEvent;
use App\Domains\Audit\Enums\AuditModule;
use App\Domains\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class CategoryService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getAll(array $params = []): LengthAwarePaginator
    {
        $query = Category::query();

        QueryFilter::apply(
            $query,
            $params,
            searchableFields: ['name', 'description'],
            filterableFields: [],
            sortableFields: ['name', 'created_at'],
        );

        if (! isset($params['sort_by'])) {
            $query->latest();
        }

        return $query->paginate(
            Pagination::perPage(
                isset($params['per_page'])
                    ? (int) $params['per_page']
                    : null
            )
        );
    }

    public function create(array $data): Category
    {
        $category = Category::create($data);

        $this->auditLogger->log(
            AuditEvent::CREATED->value,
            AuditModule::CATEGORIES->value,
            "Created category {$category->name}.",
            [
                'subject_type' => Category::class,
                'subject_id' => $category->id,
                'subject_label' => $category->name,
                'new_values' => [
                    'name' => $category->name,
                    'description' => $category->description,
                    'parent_id' => $category->parent_id,
                ],
            ],
        );

        return $category;
    }

    public function update(Category $category, array $data): Category
    {
        $oldValues = [
            'name' => $category->name,
            'description' => $category->description,
            'parent_id' => $category->parent_id,
        ];

        $category->update($data);
        $category->refresh();

        $this->auditLogger->log(
            AuditEvent::UPDATED->value,
            AuditModule::CATEGORIES->value,
            "Updated category {$category->name}.",
            [
                'subject_type' => Category::class,
                'subject_id' => $category->id,
                'subject_label' => $category->name,
                'old_values' => $oldValues,
                'new_values' => [
                    'name' => $category->name,
                    'description' => $category->description,
                    'parent_id' => $category->parent_id,
                ],
            ],
        );

        return $category;
    }

    public function delete(Category $category): void
    {
        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => [
                    'This category cannot be deleted because it has products assigned to it.',
                ],
            ]);
        }

        $oldValues = [
            'name' => $category->name,
            'description' => $category->description,
            'parent_id' => $category->parent_id,
        ];

        $categoryId = $category->id;
        $categoryName = $category->name;

        DB::transaction(function () use (
            $category,
            $categoryId,
            $categoryName,
            $oldValues,
        ) {
            $category->delete();

            $this->auditLogger->log(
                AuditEvent::DELETED->value,
                AuditModule::CATEGORIES->value,
                "Deleted category {$categoryName}.",
                [
                    'subject_type' => Category::class,
                    'subject_id' => $categoryId,
                    'subject_label' => $categoryName,
                    'old_values' => $oldValues,
                ],
            );
        });
    }
}
