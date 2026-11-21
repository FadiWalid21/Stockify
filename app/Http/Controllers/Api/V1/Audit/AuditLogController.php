<?php

namespace App\Http\Controllers\Api\V1\Audit;

use App\Domains\Audit\Services\AuditLogService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Audit\AuditLogExportRequest;
use App\Http\Requests\Api\V1\Audit\AuditLogIndexRequest;
use App\Http\Resources\Api\V1\Audit\AuditLogResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(
        AuditLogIndexRequest $request,
    ): JsonResponse|\Illuminate\Http\Resources\Json\AnonymousResourceCollection {
        return AuditLogResource::collection(
            $this->auditLogService->list($request->validated())
        );
    }

    public function show(int $id): AuditLogResource
    {
        return new AuditLogResource(
            $this->auditLogService->find($id)
        );
    }

    public function export(
        AuditLogExportRequest $request,
    ): StreamedResponse {
        $query = $this->auditLogService->queryForExport(
            $request->validated()
        );

        $filename = 'audit-logs-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(
            function () use ($query) {
                $handle = fopen('php://output', 'w');

                // UTF-8 BOM helps spreadsheet applications recognize UTF-8.
                fwrite($handle, "\xEF\xBB\xBF");

                fputcsv($handle, [
                    'ID',
                    'Occurred At',
                    'Actor ID',
                    'Actor Name',
                    'Actor Email',
                    'Event',
                    'Module',
                    'Description',
                    'Subject Type',
                    'Subject ID',
                    'Old Values',
                    'New Values',
                    'Metadata',
                    'IP Address',
                    'Request ID',
                ]);

                // Use ID ordering for reliable chunk pagination.
                // Preserve all search and filter conditions.
                $query->reorder()->chunkById(
                    500,
                    function ($logs) use ($handle) {
                        foreach ($logs as $log) {
                            fputcsv($handle, [
                                $log->id,
                                $log->occurred_at?->toIso8601String(),
                                $log->user_id,
                                $log->actor_name,
                                $log->actor_email,
                                $log->event,
                                $log->module,
                                $log->description,
                                $log->subject_type,
                                $log->subject_id,
                                json_encode($log->old_values),
                                json_encode($log->new_values),
                                json_encode($log->metadata),
                                $log->ip_address,
                                $log->request_id,
                            ]);
                        }
                    },
                    'id'
                );

                fclose($handle);
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ]
        );
    }
}