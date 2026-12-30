<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\Issue;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('put')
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
        return $rules;
    }

    public function after(): array
    {
        return [function ($validator) {
            if (array_diff(array_keys($this->all()), array_keys($this->rules()))) {
                $validator->errors()->add('request', 'Unexpected report fields.');
            }
        }];
    }
}
