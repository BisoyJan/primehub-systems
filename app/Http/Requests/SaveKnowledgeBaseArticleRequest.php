<?php

namespace App\Http\Requests;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseRevision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveKnowledgeBaseArticleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // FormData omits empty arrays; treat omitted selections as empty.
        $this->merge([
            'tag_ids' => $this->input('tag_ids', []),
            'retained_attachment_ids' => $this->input('retained_attachment_ids', []),
            'is_restricted' => $this->boolean('is_restricted'),
            'audience_roles' => $this->input('audience_roles', []),
            'audience_user_ids' => $this->input('audience_user_ids', []),
        ]);
    }

    public function authorize(): bool
    {
        $article = $this->route('article');

        return $article
            ? $this->user()->can('update', $article)
            : $this->user()->can('create', KnowledgeBaseArticle::class);
    }

    public function rules(): array
    {
        $article = $this->route('article');

        return [
            'base_revision_id' => [$article ? 'required' : 'nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:100000'],
            'type' => ['required', Rule::in(array_keys(KnowledgeBaseRevision::TYPES))],
            'category_id' => ['nullable', 'integer', Rule::exists('knowledge_base_categories', 'id')->where(
                fn ($query) => $query->where('is_active', true)->orWhere('id', $article?->currentRevision?->category_id)
            )],
            'tag_ids' => ['present', 'array', 'max:10'],
            'tag_ids.*' => ['integer', 'distinct', Rule::exists('knowledge_base_tags', 'id')->where(
                fn ($query) => $query->where('is_active', true)->orWhereIn('id', $article?->currentRevision?->tags->modelKeys() ?? [])
            )],
            'retained_attachment_ids' => ['present', 'array', 'max:10'],
            'retained_attachment_ids.*' => ['integer', 'distinct', Rule::exists('knowledge_base_attachments', 'id')->where('article_id', $article?->id ?? 0)],
            'is_restricted' => ['required', 'boolean'],
            'audience_roles' => ['present', 'array'],
            'audience_roles.*' => ['string', 'distinct', Rule::in(config('permissions.roles'))],
            'audience_user_ids' => ['present', 'array', 'max:500'],
            'audience_user_ids.*' => ['integer', 'distinct', 'min:1'],
            'attachments' => ['sometimes', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:10240', 'extensions:jpg,jpeg,png,webp,pdf,docx,xlsx,pptx,txt,csv', 'mimes:jpg,jpeg,png,webp,pdf,docx,xlsx,pptx,txt,csv'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $retained = $this->input('retained_attachment_ids', []);
            $files = $this->file('attachments', []);
            if (is_array($retained) && is_array($files) && count($retained) + count($files) > 10) {
                $validator->errors()->add('attachments', 'A revision may contain at most 10 files, including retained files.');
            }
            if (is_array($files)) {
                foreach ($files as $index => $file) {
                    if ($file->isValid() && in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'])
                        && @getimagesize($file->getPathname()) === false) {
                        $validator->errors()->add("attachments.$index", 'Upload a valid JPG, PNG, or WebP image.');
                    }
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'base_revision_id.required' => 'Reload the article before saving.',
            'title.required' => 'Enter an article title.',
            'body.required' => 'Write the article content.',
            'body.max' => 'The article content is too long. Shorten it or move detail into an attachment.',
            'attachments.*.max' => 'Each file must be 10 MB or smaller.',
            'attachments.*.mimes' => 'Upload an allowed image or document type.',
            'attachments.*.extensions' => 'This file extension is not allowed.',
            'retained_attachment_ids.*.exists' => 'One of the selected files does not belong to this article.',
            'audience_roles.*.in' => 'One of the selected roles is not valid.',
            'audience_user_ids.max' => 'Select at most 500 individual users. Tick a whole role to include more people.',
        ];
    }
}
