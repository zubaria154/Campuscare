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
            'assigned_to', 'location_building', 'location_floor', 'location_room', 'created_at', 'updated_at',
        ]) + [
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($file) => [
                'id' => $file->id,
                'url' => URL::temporarySignedRoute('photo', now()->addMinutes(10), ['attachment' => $file->id], false),
            ])),
        ];
    }
}
