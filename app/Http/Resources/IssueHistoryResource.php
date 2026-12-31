<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IssueHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'old_status' => $this->old_status,
            'new_status' => $this->new_status,
            'created_at' => $this->created_at,
            $this->mergeWhen($request->user()->role !== 'student', [
                'changed_by' => $this->changed_by,
                'note' => $this->note,
            ]),
        ];
    }
}
