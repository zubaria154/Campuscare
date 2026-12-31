<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class IssueListResource extends IssueResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'location' => implode(', ', [$this->location_building, $this->location_floor, $this->location_room]),
            'category' => $this->category->name,
            'department' => $this->department?->name,
            'following' => (bool) $this->following,
        ];
    }
}
