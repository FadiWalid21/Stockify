<?php

namespace App\Domains\Audit\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AuditLogService
{
    public function list(array $params = []): LengthAwarePaginator
    {
        return $this->buildQuery($params)->paginate(
            Pagination::perPage($params['per_page'] ?? null)
        );
    }

    public function find(int $id): AuditLog
    {
        return AuditLog::query()->findOrFail($id);
    }

    public function queryForExport(array $params = []): Builder
    {
        return $this->buildQuery($params);
    }

    /**
     * Build the shared tenant-scoped audit log query.
     */
    private function buildQuery(array $params = []): Builder
    {
        $query = AuditLog::query();

        QueryFilter::apply(
            $query,
            $params,
            [
                'description',
                'actor_name',
                'actor_email',
                'event',
                'module',
                'subject_type',
            ],
            [
                'event',
                'module',
                'user_id',
            ],
            [
                'occurred_at',
                'event',
                'module',
                'actor_name',
                'created_at',
            ],
        );

        if (! empty($params['date_from'])) {
            $query->whereDate(
                'occurred_at',
                '>=',
                $params['date_from']
            );
        }

        if (! empty($params['date_to'])) {
            $query->whereDate(
                'occurred_at',
                '<=',
                $params['date_to']
            );
        }

        if (! empty($params['subject_type'])) {
            $query->where(
                'subject_type',
                $params['subject_type']
            );
        }

        if (! empty($params['subject_id'])) {
            $query->where(
                'subject_id',
                $params['subject_id']
            );
        }

        if (empty($params['sort_by'])) {
            $query->orderByDesc('occurred_at');
        }

        return $query;
    }
}