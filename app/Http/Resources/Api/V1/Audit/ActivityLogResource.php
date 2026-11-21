<?php

namespace App\Http\Resources\Api\V1\Audit;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor' => [
                'user_id' => $this->user_id,
                'name' => $this->actor_name,
            ],
            'event' => $this->event,
            'module' => $this->module,
            'description' => $this->description,
            'subject' => [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
                'label' => $this->subject_label,
            ],
            'metadata' => $this->metadata,
            'occurred_at' => $this->occurred_at?->toISOString(),
        ];
    }
}