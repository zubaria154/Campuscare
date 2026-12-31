<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\Issue;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->isMethod('put') || $this->isMethod('patch'))
            ? $this->user()->can('update', $this->route('issue'))
            : $this->user()->can('create', Issue::class);
    }

    public function rules(): array
    {
        $rules = [
            'title' => 'required|string|max:100',
            'description' => 'required|string|max:5000',
            'category_id' => 'required|integer|exists:categories,id,is_active,1',
            'priority' => 'required|in:low,medium,high',
            'location_building' => 'required|string|max:255',
            'location_floor' => 'required|string|max:255',
            'location_room' => 'required|string|max:255',
        ];
        if ($this->isMethod('post')) {
            $rules['photo'] = ['bail', 'sometimes', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/webp',
                'extensions:jpg,jpeg,png,webp', 'image', 'dimensions:max_width=8192,max_height=8192'];
        }
        if ($this->isMethod('patch')) {
            foreach ($rules as $field => $rule) {
                $rules[$field] = 'sometimes|'.$rule;
            }
        }
        return $rules;
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($this->isMethod('patch') && !array_intersect_key($this->all(), $this->rules())) {
                $validator->errors()->add('request', 'Provide at least one editable field.');
            }
            if (array_diff(array_keys($this->all()), array_keys($this->rules()))) {
                $validator->errors()->add('request', 'Unexpected report fields.');
            }
        }];
    }
}
