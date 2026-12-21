<?php

namespace App\Services;

use App\Models\Character;
use App\Models\Tag;
use App\Models\Work;
use App\Support\CharacterCsvUpdateOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CharacterCsvImportService
{
    public function __construct(
        private readonly CharacterWorkLinkService $workLinkService
    ) {
    }

    private const ALLOWED_STATUSES = ['draft', 'published', 'private'];

    /** characters テーブルの列（取り込み1回につき1度だけ取得する） */
    private ?array $characterColumns = null;

    /** 通常の項目（タグ・作品の紐づけ以外）として取り込める列 */
    private const IMPORTABLE_COLUMNS = [
        'name_kana', 'real_name', 'aliases', 'name_english', 'voice_actors', 'gender', 'age', 'birthday', 'height', 'weight',
        'blood_type', 'birthplace', 'species', 'affiliation', 'school_grade_class', 'occupation_position',
        'family_structure', 'appearance', 'personality', 'first_person', 'second_person', 'basic_tone',
        'catchphrases', 'distinctive_speech', 'tone_by_relationship', 'short_quote_examples', 'abilities',
        'background', 'story_activities', 'source_title', 'source_url', 'source_type', 'source_reliability',
        'source_checked_at', 'spoiler_level', 'seo_title', 'seo_description', 'seo_keywords',
        'display_order',
    ];

    /**
     * @param  int       $offset  何行目（データ行・0始まり）から処理するか
     * @param  int|null  $limit   何行処理するか（null＝最後まで）
     */
    public function import(
        string $path,
        ?int $defaultWorkId,
        string $defaultStatus = 'draft',
        ?CharacterCsvUpdateOptions $options = null,
        int $offset = 0,
        ?int $limit = null
    ): array {
        $options ??= CharacterCsvUpdateOptions::legacyDefaults();

        [$handle, $header, $error] = $this->open($path);
        if ($error !== null) {
            return $this->emptyResult([$error]);
        }

        $hasId = in_array('character_id', $header, true) || in_array('id', $header, true);
        $hasName = in_array('name', $header, true) || in_array('character_name', $header, true);
        $hasWork = in_array('work_id', $header, true) || in_array('primary_work_id', $header, true);
        $legacy = $options->mode === CharacterCsvUpdateOptions::MODE_ALL
            && $options->blankMode === CharacterCsvUpdateOptions::BLANK_CLEAR;

        $missingHeaders = [];
        if ($legacy || ! $hasId) {
            // 新規登録を含む取り込みでは、作品と名前の列が必要
            if (! $hasWork && ! $defaultWorkId) {
                $missingHeaders[] = 'work_id または primary_work_id';
            }
            if (! $hasName) {
                $missingHeaders[] = 'name または character_name';
            }
        }
        if ($missingHeaders !== []) {
            fclose($handle);

            return $this->emptyResult(['必須ヘッダーが不足しています: '.implode(', ', $missingHeaders)]);
        }

        $result = $this->emptyResult([]);
        $index = -1;          // データ行の番号（0始まり）
        $lineNumber = 1;      // CSV上の行番号（ヘッダーが1行目）
        $end = $limit === null ? null : $offset + $limit;

        DB::transaction(function () use ($handle, $header, $defaultWorkId, $defaultStatus, $options, $legacy, $offset, $end, &$result, &$index, &$lineNumber): void {
            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $lineNumber++;
                $index++;

                if ($index < $offset) {
                    continue;
                }
                if ($end !== null && $index >= $end) {
                    break;
                }
                $result['processed']++;

                if ($this->isEmptyRow($row)) {
                    $result['skipped']++;
                    continue;
                }

                $row = array_pad($row, count($header), '');
                $data = array_combine($header, array_slice($row, 0, count($header)));
                if (! is_array($data)) {
                    $result['errors'][] = "{$lineNumber}行目: CSV行の読み込みに失敗しました。";
                    continue;
                }
                $data = $this->applyLegacyAliases($data);

                try {
                    // 1行ごとにセーブポイント：途中で失敗した行は、その行の変更をすべて取り消す
                    $rowResult = $result;
                    DB::transaction(function () use ($data, $defaultWorkId, $defaultStatus, $options, $legacy, &$rowResult): void {
                        $this->importRow($data, $defaultWorkId, $defaultStatus, $options, $legacy, $rowResult);
                    });
                    $result = $rowResult;
                } catch (\InvalidArgumentException $exception) {
                    $result['errors'][] = "{$lineNumber}行目: {$exception->getMessage()}";
                }
            }
        });

        fclose($handle);

        return $result;
    }

    /** データ行の数（空行も含む）。進み具合の表示に使う */
    public function countRows(string $path): int
    {
        [$handle, , $error] = $this->open($path);
        if ($error !== null) {
            return 0;
        }
        $count = 0;
        while (fgetcsv($handle, null, ',', '"', '') !== false) {
            $count++;
        }
        fclose($handle);

        return $count;
    }

    /**
     * 1行分を登録・更新する。行のエラーは InvalidArgumentException で知らせる
     */
    private function importRow(array $data, ?int $defaultWorkId, string $defaultStatus, CharacterCsvUpdateOptions $options, bool $legacy, array &$result): void
    {
        $characterId = $this->intOrNull($data['character_id'] ?? ($data['id'] ?? null));
        $character = $characterId ? Character::query()->whereKey($characterId)->first() : null;

        $name = $this->clean($data['name'] ?? ($data['character_name'] ?? ''));
        $csvWorkId = $this->intOrNull($data['primary_work_id'] ?? ($data['work_id'] ?? null));
        $hasWorkInfo = $csvWorkId !== null || $defaultWorkId !== null || $this->clean($data['work_ids'] ?? '') !== '';

        // ---------- 新規登録 ----------
        if (! $character) {
            if (! $options->shouldCreate()) {
                $result['ignored']++;

                return;
            }
            $workId = $csvWorkId ?: $defaultWorkId;
            if (! $workId) {
                throw new \InvalidArgumentException('work_id または primary_work_id は必須です。');
            }
            if ($name === '') {
                throw new \InvalidArgumentException('name は必須です。');
            }
            $linkedWorkIds = $this->validatedWorkIds($data, $workId);

            $payload = ['work_id' => $workId, 'name' => $name, 'status' => $this->status($data, $defaultStatus)];
            foreach ($this->presentColumns($data) as $column) {
                $payload[$column] = $this->normalizeColumn($column, $this->nullableText($data[$column]));
            }

            $character = Character::query()->create($payload);
            $this->workLinkService->sync($character, $linkedWorkIds, $workId);
            $this->applyTags($character, $data, $options->tagMode === CharacterCsvUpdateOptions::TAGS_DETACH ? CharacterCsvUpdateOptions::TAGS_REPLACE : $options->tagMode);
            $result['created']++;
            $result['imported']++;

            return;
        }

        // ---------- 既存キャラクターの更新 ----------
        if (! $options->shouldUpdate()) {
            $result['ignored']++;

            return;
        }

        $payload = [];

        if ($options->updates('name') && (array_key_exists('name', $data) || array_key_exists('character_name', $data))) {
            if ($name !== '') {
                $payload['name'] = $name;
            } elseif ($legacy) {
                throw new \InvalidArgumentException('name は必須です。');
            }
        }

        if ($options->updates('status') && array_key_exists('status', $data)) {
            $raw = $this->clean($data['status']);
            if ($raw !== '') {
                $payload['status'] = $this->status($data, $defaultStatus);
            } elseif ($options->clearsBlanks()) {
                $payload['status'] = $defaultStatus; // 空欄は既定の状態に（従来どおり）
            }
        }

        foreach ($this->presentColumns($data) as $column) {
            if (! $options->updates($column)) {
                continue;
            }
            $value = $this->nullableText($data[$column]);
            if ($value === null && ! $options->clearsBlanks()) {
                continue; // 空欄は今の値のまま
            }
            $payload[$column] = $this->normalizeColumn($column, $value);
        }

        $syncWorks = null;
        if ($options->updates(CharacterCsvUpdateOptions::FIELD_WORKS) && $hasWorkInfo) {
            $workId = $csvWorkId ?: ($defaultWorkId ?: (int) $character->work_id);
            $syncWorks = [$this->validatedWorkIds($data, $workId), $workId];
            $payload['work_id'] = $workId;
        } elseif ($legacy && ! $hasWorkInfo) {
            throw new \InvalidArgumentException('work_id または primary_work_id は必須です。');
        }

        if ($payload !== []) {
            $character->update($payload);
        }
        if ($syncWorks !== null) {
            $this->workLinkService->sync($character, $syncWorks[0], $syncWorks[1]);
        }
        if ($options->updates(CharacterCsvUpdateOptions::FIELD_TAGS)) {
            $this->applyTags($character, $data, $options->tagMode);
        }

        $result['updated']++;
        $result['imported']++;
    }

    /** @return array{0: resource|null, 1: array, 2: string|null} */
    private function open(string $path): array
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            return [null, [], 'CSVファイルを読み込めませんでした。'];
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8,SJIS-win,CP932');

        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, $content);
        rewind($handle);

        $header = fgetcsv($handle, null, ',', '"', '');
        if (! is_array($header)) {
            fclose($handle);

            return [null, [], 'CSVのヘッダー行を読み込めませんでした。'];
        }

        return [$handle, array_map(fn ($v) => $this->normalizeHeader((string) $v), $header), null];
    }

    /** CSVにあり、かつテーブルにある通常の列 */
    private function presentColumns(array $data): array
    {
        $this->characterColumns ??= Schema::getColumnListing('characters');

        return array_values(array_filter(
            self::IMPORTABLE_COLUMNS,
            fn (string $column) => array_key_exists($column, $data) && in_array($column, $this->characterColumns, true)
        ));
    }

    private function status(array $data, string $defaultStatus): string
    {
        $status = $this->clean($data['status'] ?? '') ?: $defaultStatus;
        if (! in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException('status は draft / published / private のいずれかを指定してください。');
        }

        return $status;
    }

    private function validatedWorkIds(array $data, int $workId): array
    {
        $linkedWorkIds = $this->parseWorkIds($data['work_ids'] ?? '', $workId);
        $existing = Work::query()->whereIn('id', $linkedWorkIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff($linkedWorkIds, $existing));
        if ($missing !== []) {
            throw new \InvalidArgumentException('存在しない作品IDがあります: '.implode(',', $missing));
        }

        return $linkedWorkIds;
    }

    private function normalizeColumn(string $column, ?string $value): ?string
    {
        return match ($column) {
            'source_type' => $this->normalizeEnum($value, Character::SOURCE_TYPES, 'source_type'),
            'source_reliability' => $this->normalizeEnum($value, Character::SOURCE_RELIABILITIES, 'source_reliability'),
            'spoiler_level' => $this->normalizeEnum($value, Character::SPOILER_LEVELS, 'spoiler_level'),
            'source_checked_at' => $this->normalizeDate($value),
            'display_order' => $this->normalizeDisplayOrder($value),
            default => $value,
        };
    }

    private function parseWorkIds(mixed $value, int $primaryWorkId): array
    {
        $ids = collect(
            preg_split(
                '/[,、\s]+/u',
                $this->clean($value)
            ) ?: []
        )
            ->filter(fn (string $id) => ctype_digit($id))
            ->map(fn (string $id) => (int) $id)
            ->push($primaryWorkId)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        return $ids;
    }

    /**
     * タグ：replace＝置き換え（補足は残る）／append＝追加／detach＝外す。タグ列が無ければ何もしない
     */
    private function applyTags(Character $character, array $data, string $mode): void
    {
        if (! array_key_exists('tag_ids', $data) && ! array_key_exists('tag_names', $data)) {
            return;
        }

        $tagIds = collect(preg_split('/[,、\s]+/u', $this->clean($data['tag_ids'] ?? '')) ?: [])
            ->filter(fn (string $value) => ctype_digit($value))
            ->map(fn (string $value) => (int) $value);
        $tagNames = collect(preg_split('/[,、\n]+/u', $this->clean($data['tag_names'] ?? '')) ?: [])
            ->map(fn (string $value) => trim($value))
            ->filter();

        $resolvedIds = Tag::query()->whereIn('id', $tagIds->all())->pluck('id');
        if ($tagNames->isNotEmpty()) {
            $resolvedIds = $resolvedIds->merge(Tag::query()->whereIn('name', $tagNames->all())->pluck('id'));
        }
        $ids = $resolvedIds->map(fn ($id) => (int) $id)->unique()->values()->all();

        match ($mode) {
            CharacterCsvUpdateOptions::TAGS_APPEND => $character->tags()->syncWithoutDetaching($ids),
            CharacterCsvUpdateOptions::TAGS_DETACH => $character->tags()->detach($ids),
            default => $character->tags()->sync($ids),
        };
    }

    private function applyLegacyAliases(array $data): array
    {
        $aliases = [
            'grade_class' => 'school_grade_class',
            'tone' => 'basic_tone',
            'tone_examples' => 'short_quote_examples',
            'cv' => 'voice_actors',
            'voice_actor' => 'voice_actors',
        ];

        foreach ($aliases as $old => $new) {
            if (
                ! array_key_exists($new, $data)
                && array_key_exists($old, $data)
            ) {
                $data[$new] = $data[$old];
            }
        }

        return $data;
    }

    private function normalizeEnum(
        ?string $value,
        array $options,
        string $field
    ): ?string {
        if ($value === null) {
            return null;
        }

        if (array_key_exists($value, $options)) {
            return $value;
        }

        $key = array_search($value, $options, true);

        if ($key !== false) {
            return (string) $key;
        }

        throw new \InvalidArgumentException(
            "{$field} の値「{$value}」は使用できません。"
        );
    }

    /** 表示順：0〜99999の整数（全角数字も可）。空欄は未設定 */
    private function normalizeDisplayOrder(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = mb_convert_kana(trim($value), 'n');
        if (! ctype_digit($digits) || (int) $digits > 99999) {
            throw new \InvalidArgumentException("display_order（表示順）は0〜99999の整数で入力してください：{$value}");
        }

        return (string) (int) $digits;
    }

    private function normalizeDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        foreach (['Y-m-d', 'Y/m/d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);

            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        throw new \InvalidArgumentException(
            "source_checked_at は YYYY-MM-DD 形式で入力してください。"
        );
    }

    private function normalizeHeader(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;

        return Str::of($value)
            ->trim()
            ->lower()
            ->replace([' ', '-'], '_')
            ->toString();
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

    private function clean(mixed $value): string
    {
        return trim((string) $value);
    }

    private function nullableText(mixed $value): ?string
    {
        $value = $this->clean($value);

        return $value === '' ? null : $value;
    }

    private function intOrNull(mixed $value): ?int
    {
        $value = $this->clean($value);

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }

    private function emptyResult(array $errors): array
    {
        return [
            'imported' => 0,
            'updated' => 0,
            'created' => 0,
            'skipped' => 0,
            'ignored' => 0,
            'processed' => 0,
            'errors' => $errors,
        ];
    }
}
