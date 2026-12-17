<?php

namespace App\Http\Requests\Admin\Tag;

use App\Support\TagTaxonomy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $type = TagTaxonomy::resolveType($this->input('type')) ?? $this->input('type');
        $subcategory = filled($this->input('subcategory')) && is_string($type)
            ? (TagTaxonomy::resolveSubcategory($type, $this->input('subcategory')) ?? $this->input('subcategory'))
            : null;

        $this->merge([
            'type' => $type,
            'subcategory' => $subcategory,
            'applies_to' => TagTaxonomy::resolveAppliesTo($this->input('applies_to')) ?? $this->input('applies_to'),
            'aliases' => filled($this->input('aliases'))
                ? implode("\n", TagTaxonomy::splitAliases($this->input('aliases')))
                : null,
            'sort_order' => filled($this->input('sort_order')) ? $this->input('sort_order') : 0,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'reading' => ['nullable', 'string', 'max:255', 'regex:/^[\p{Hiragana}\p{Katakana}ー・\s\x{3000}A-Za-z0-9]*$/u'],
            'aliases' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::in(TagTaxonomy::typeKeys())],
            'subcategory' => ['nullable', Rule::in(TagTaxonomy::subcategoryKeys((string) $this->input('type')))],
            'applies_to' => ['nullable', Rule::in(TagTaxonomy::appliesToKeys())],
            'summary' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'writing_notes' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'status' => ['nullable', 'in:draft,published,private'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => '種類は「'.implode('／', TagTaxonomy::TYPES).'」から選んでください。',
            'subcategory.in' => '小分類が種類に合っていません。選び直してください。',
            'reading.regex' => 'よみがなは、ひらがな・カタカナ・英数字で入力してください。',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'タグ名',
            'reading' => 'よみがな',
            'aliases' => '別名・表記ゆれ',
            'type' => '種類',
            'subcategory' => '小分類',
            'applies_to' => '付けられる対象',
            'summary' => '短い説明',
            'description' => '詳しい説明',
            'writing_notes' => '二次創作で使うときのポイント',
            'sort_order' => '表示順',
            'status' => '状態',
        ];
    }
}
