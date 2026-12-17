<?php

namespace App\Http\Requests\Admin\Character;

use Illuminate\Foundation\Http\FormRequest;

class ImportCharacterCsvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'work_id' => ['nullable', 'exists:works,id'],
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'default_status' => ['nullable', 'in:draft,published,private'],
            'update_mode' => ['nullable', 'in:'.implode(',', array_keys(\App\Support\CharacterCsvUpdateOptions::MODES))],
            'update_fields' => ['nullable', 'array'],
            'update_fields.*' => ['string', 'in:'.implode(',', \App\Support\CharacterCsvUpdateOptions::allFields())],
            'blank_value_mode' => ['nullable', 'in:keep,clear'],
            'tag_mode' => ['nullable', 'in:'.implode(',', array_keys(\App\Support\CharacterCsvUpdateOptions::TAG_MODES))],
        ];
    }

    public function attributes(): array
    {
        return [
            'work_id' => '登録先の作品',
            'csv_file' => 'CSVファイル',
            'default_status' => '初期状態',
            'update_mode' => '更新方法',
            'update_fields' => '更新する項目',
            'blank_value_mode' => 'CSVの空欄',
            'tag_mode' => 'タグの更新方法',
        ];
    }
}
