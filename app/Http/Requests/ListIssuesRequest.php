<?php

namespace App\Http\Requests;

use App\Enums\IssueStatus;
use App\Enums\Priority;
use App\Support\IssueQueue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListIssuesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->status === 'active'
            && in_array($this->user()->role, ['student', 'staff', 'admin'], true);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('status') === 'open') {
            $this->merge(['status' => IssueStatus::Submitted->value]);
        }
    }

    public function rules(): array
    {
        $rules = IssueQueue::FILTER_RULES + [
            'q' => ['sometimes', 'required', 'string', 'max:100'],
            'unassigned' => ['sometimes', 'required', 'integer', 'in:1'],
            'location' => ['sometimes', 'required', 'string', 'max:100'],
            'category_id' => ['bail', 'sometimes', 'required', 'integer', 'min:1', 'exists:categories,id'],
            'status' => ['sometimes', 'required', 'string', Rule::enum(IssueStatus::class)],
            'status_group' => ['sometimes', 'required', 'string', 'in:active', 'prohibits:status'],
            'priority' => ['sometimes', 'required', 'string', Rule::enum(Priority::class)],
            // Both the day and the exclusive next-day bound must be valid MySQL dates.
            'date' => ['bail', 'sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before:9999-12-31'],
            'following' => ['sometimes', 'required', 'integer', 'in:1'],
            'sort' => ['sometimes', 'required', 'string', 'in:newest,oldest,priority'],
            'page' => ['sometimes', 'required', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ];

        // Accept both the group contract and the Vue client, but never pick between conflicting values.
        foreach (['search' => 'q', 'category' => 'category_id'] as $alias => $field) {
            $rules[$alias] = $rules[$field];
            if ($this->has($field)) {
                $rules[$alias][] = 'same:'.$field;
            }
        }

        return $rules;
    }
}
