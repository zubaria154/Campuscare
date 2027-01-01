<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('rate', $this->route('issue'));
    }

    public function rules(): array
    {
        return [
            'rating' => ['bail', 'required', 'integer:strict', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'id' => 'missing',
            'user_id' => 'missing',
            'reporter_id' => 'missing',
            'issue_id' => 'missing',
            'created_at' => 'missing',
            'updated_at' => 'missing',
        ];
    }
}
