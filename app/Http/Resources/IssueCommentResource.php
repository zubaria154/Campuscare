<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IssueCommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Older records may point to a parent in another issue or visibility group.
        $parent = $this->parent;
        $sameThread = $parent && $parent->issue_id === $this->issue_id
            && (bool) $parent->is_internal === (bool) $this->is_internal;

        return $this->resource->only(['id', 'issue_id', 'user_id', 'body', 'created_at', 'updated_at']) + [
            'author' => $this->author->only(['id', 'name', 'role']),
            'is_internal' => (bool) $this->is_internal,
            'parent_id' => $sameThread ? $parent->id : null,
        ];
    }
}
