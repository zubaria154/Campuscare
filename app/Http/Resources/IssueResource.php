<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

class IssueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only([
            'id', 'title', 'description', 'category_id', 'priority', 'status', 'reporter_id',
            'assigned_to', 'department_id', 'target_hours', 'resolved_at',
            'location_building', 'location_floor', 'location_room', 'created_at', 'updated_at',
        ]) + [
            'review' => $this->whenLoaded('feedback', fn () => $this->feedback->first()?->only(['rating', 'comment'])),
            'history' => $this->whenLoaded('history', fn () => IssueHistoryResource::collection($this->history)),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($file) => [
                'id' => $file->id,
                'url' => URL::temporarySignedRoute('photo', now()->addMinutes(10), ['attachment' => $file->id], false),
            ])),
        ];
    }
}
