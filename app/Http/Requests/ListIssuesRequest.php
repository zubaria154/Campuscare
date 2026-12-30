<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListIssuesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->status === 'active'
            && in_array($this->user()->role, ['student', 'staff', 'admin'], true);
    }

    public function rules(): array
    {
        return [
            'q' => 'sometimes|required|string|max:100',
            'location' => 'sometimes|required|string|max:100',
            'category_id' => 'sometimes|required|integer|exists:categories,id',
            'status' => 'sometimes|required|in:submitted,acknowledged,assigned,in_progress,resolved,closed',
            'priority' => 'sometimes|required|in:low,medium,high',
            'date' => 'sometimes|required|date_format:Y-m-d',
            'sort' => 'sometimes|required|in:newest,oldest,priority',
            'page' => 'sometimes|required|integer|min:1|max:1000000',
        ];
    }
}
