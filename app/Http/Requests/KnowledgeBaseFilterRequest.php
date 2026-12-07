<?php

namespace App\Http\Requests;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseRevision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KnowledgeBaseFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', KnowledgeBaseArticle::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'category_id' => ['nullable', 'integer', 'exists:knowledge_base_categories,id'],
            'tag_id' => ['nullable', 'integer', 'exists:knowledge_base_tags,id'],
            'type' => ['nullable', Rule::in(array_keys(KnowledgeBaseRevision::TYPES))],
            'bookmarks' => ['sometimes', 'boolean'],
            'archived' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return ['search.max' => 'Search must be 200 characters or fewer.', 'page.min' => 'Choose a valid page.'];
    }
}
