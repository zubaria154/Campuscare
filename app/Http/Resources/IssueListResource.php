<?php

namespace App\Http\Resources;

class IssueListResource extends IssueResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + [
            'location' => implode(', ', [$this->location_building, $this->location_floor, $this->location_room]),
            'category' => $this->category->name,
        ];
    }
}
