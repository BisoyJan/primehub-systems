<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class KnowledgeBaseTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'base_revision_id' => ['required', 'integer', 'min:1'],
            'reason' => [$this->routeIs('knowledge-base.reject') ? 'required' : 'nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['base_revision_id.required' => 'Reload this article before continuing.', 'reason.required' => 'Explain what must change before this article can be published.'];
    }
}
