<?php

namespace App\Domains\Audit\Services;

use App\Domains\Audit\Models\ActivityLog;
use App\Support\Query\Pagination;
use App\Support\Query\QueryFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ActivityLogService
{
    public function list(array $params = []): LengthAwarePaginator
    {
        $query = ActivityLog::query();

        QueryFilter::apply(
            $query,
            $params,
            [
                'description',
                'actor_name',
                'event',
                'module',
                'subject_label',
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

        return $query->paginate(
            Pagination::perPage($params['per_page'] ?? null)
        );
    }

    public function find(int $id): ActivityLog
    {
        return ActivityLog::query()->findOrFail($id);
    }
}