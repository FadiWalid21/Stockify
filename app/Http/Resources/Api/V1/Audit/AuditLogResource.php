<?php

namespace App\Http\Resources\Api\V1\Audit;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor' => [
                'user_id' => $this->user_id,
                'name' => $this->actor_name,
                'email' => $this->actor_email,
            ],
            'event' => $this->event,
            'module' => $this->module,
            'description' => $this->description,
            'subject' => [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
            ],
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
            'request_id' => $this->request_id,
            'occurred_at' => $this->occurred_at?->toISOString(),
        ];
    }
}