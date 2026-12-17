<?php

namespace App\Services;

use App\Models\Tag;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TagCsvImportService
{
    public function __construct(private TagService $tagService)
    {
    }

    public function import(string $filePath, string $defaultStatus = 'draft'): array
    {
        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages(['csv_file' => 'CSVファイルを開けませんでした。']);
        }

        $header = fgetcsv($handle);

        if ($header === false) {
            fclose($handle);
            throw ValidationException::withMessages(['csv_file' => 'CSVファイルが空です。']);
        }

        $header = $this->normalizeHeader($header);

        if (! in_array('name', $header, true)) {
            fclose($handle);
            throw ValidationException::withMessages(['csv_file' => 'CSVに必須列 name がありません。']);
        }

        $imported = 0;
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            if ($this->isEmptyRow($row)) {
                $skipped++;
                continue;
            }

            $row = $this->fixRowLength($row, count($header));
            $data = array_combine($header, $row);

            if ($data === false) {
                $errors[] = "{$rowNumber}行目：列数が一致しません。";
                continue;
            }

            $data = $this->normalizeData($data);

            $tagId = $this->intOrNull($data['tag_id'] ?? ($data['id'] ?? null));

            $existingTag = $tagId
                ? Tag::query()->whereKey($tagId)->first()
                : null;

            // 列が無い項目は、既存タグの更新なら今の値を残す
            // 状態：列があればその値（空なら既定値）、列が無ければ既存タグは今の状態のまま
            $status = array_key_exists('status', $data)
                ? ($data['status'] ?: $defaultStatus)
                : ($existingTag?->status ?: $defaultStatus);
            $tagData = ['name' => $data['name'] ?? null, 'status' => $status];
            foreach (['reading', 'aliases', 'type', 'subcategory', 'applies_to', 'summary', 'description', 'writing_notes', 'sort_order'] as $column) {
                if (array_key_exists($column, $data)) {
                    $tagData[$column] = $data[$column];
                } elseif ($existingTag) {
                    $tagData[$column] = $existingTag->{$column};
                }
            }
            $tagData = TagService::prepareImportInput($tagData);

            $validator = Validator::make(
                $tagData,
                TagService::importRules($tagData['type']),
                TagService::importMessages(),
                ['name' => 'タグ名']
            );

            if ($validator->fails()) {
                $errors[] = "{$rowNumber}行目：" . implode(' / ', $validator->errors()->all());
                continue;
            }

            if ($existingTag) {
                $values = $validator->validated();
                if (empty($values['applies_to'])) {
                    $values['applies_to'] = $existingTag->applies_to ?: \App\Support\TagTaxonomy::defaultAppliesTo($values['type']);
                }
                $existingTag->update($values);
                $updated++;
            } else {
                $this->tagService->create($validator->validated());
                $created++;
            }

            $imported++;
        }

        fclose($handle);

        return compact('imported', 'created', 'updated', 'skipped', 'errors');
    }

    private function normalizeHeader(array $header): array
    {
        return array_map(function ($value) {
            $value = preg_replace('/^\xEF\xBB\xBF/', '', (string) $value);
            return trim($value);
        }, $header);
    }

    private function normalizeData(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            $value = is_string($value) ? trim($value) : $value;
            $normalized[$key] = $value === '' ? null : $value;
        }

        return $normalized;
    }

    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function fixRowLength(array $row, int $count): array
    {
        return count($row) < $count
            ? array_pad($row, $count, null)
            : array_slice($row, 0, $count);
    }

    private function intOrNull(mixed $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }
}
