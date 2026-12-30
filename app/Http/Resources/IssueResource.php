<?php

namespace App\Http\Resources;

use Illuminate\Support\Facades\URL;
use Illuminate\Http\Resources\Json\JsonResource;

class IssueResource extends JsonResource
{
    public function toArray($request): array
    {
        return $this->resource->only(['id','title','description','category_id','priority','status','reporter_id','location_building','location_floor','location_room','created_at']) + [
            'review' => $this->whenLoaded('feedback', fn () => $this->feedback->first()?->only(['rating','comment'])),
            'following' => $this->whenHas('following'),
            'can_edit' => $request->user()->can('update', $this->resource),
            'can_delete' => $request->user()->can('delete', $this->resource),
            'photos' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => URL::temporarySignedRoute(
                    'issues.photo',
                    now()->addMinutes(5),
                    ['issue' => $this->id, 'attachment' => $photo->id],
                    false
                ),
            ])),
            'technician' => $this->whenLoaded('assignee', fn () => $this->assignee->name),
            'department' => $this->whenLoaded('department', fn () => $this->department->name),
            'history' => $this->whenLoaded('history', fn () => $this->history->map->only($request->user()->role === 'student' ? ['new_status', 'created_at'] : ['new_status', 'created_at', 'note'])),
        ];
    }
}
