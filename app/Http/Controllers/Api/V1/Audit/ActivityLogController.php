<?php

namespace App\Http\Controllers\Api\V1\Audit;

use App\Domains\Audit\Services\ActivityLogService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Audit\ActivityLogIndexRequest;
use App\Http\Resources\Api\V1\Audit\ActivityLogResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActivityLogController extends Controller
{
    public function __construct(
        private ActivityLogService $activityLogService,
    ) {}

    public function index(
        ActivityLogIndexRequest $request
    ): AnonymousResourceCollection {
        $logs = $this->activityLogService->list(
            $request->validated()
        );

        return ActivityLogResource::collection($logs);
    }

    public function show(int $id): ActivityLogResource
    {
        return new ActivityLogResource(
            $this->activityLogService->find($id)
        );
    }
}