<?php

namespace App\Http\Requests;

use App\Models\KnowledgeBaseArticle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class KnowledgeBaseTaxonomyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageTaxonomy', KnowledgeBaseArticle::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $table = $this->route('kind') === 'categories' ? 'knowledge_base_categories' : 'knowledge_base_tags';

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique($table, 'name')->ignore($this->route('id'))],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['name.required' => 'Enter a name.', 'name.unique' => 'This name already exists.'];
    }
}
