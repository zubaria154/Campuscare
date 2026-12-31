<?php

namespace App\Http\Requests;

use App\Models\Issue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        $issue = $this->route('issue');
        return $issue ? $this->user()->can('update', $issue) : $this->user()->can('create', Issue::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->location) && count($parts = explode(',', $this->location, 3)) === 3) {
            $this->mergeIfMissing(array_combine(
                ['location_building', 'location_floor', 'location_room'], array_map('trim', $parts)
            ));
        }
    }

    public function rules(): array
    {
        $create = $this->isMethod('post');
        $mode = $create ? 'required' : 'sometimes';
        $place = [$mode, 'required', 'string', 'max:255'];

        return [
            'title' => [$mode, 'required', 'string', 'max:100'],
            'description' => [$mode, 'required', 'string', 'max:5000'],
            'category_id' => [$mode, 'required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'priority' => ['sometimes', 'in:low,medium,high'],
            'location_building' => $place,
            'location_floor' => $place,
            'location_room' => $place,
            'photo' => $create ? ['sometimes', 'image', 'mimes:jpg,jpeg,png', 'max:750', 'dimensions:max_width=8192,max_height=8192'] : ['missing'],
            'status' => ['missing'],
            'reporter_id' => ['missing'],
            'assigned_to' => ['missing'],
        ];
    }
}
