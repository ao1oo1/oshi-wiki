<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * キャラクターCSV取り込みの更新設定（作品CSVの更新設定と同じ考え方）
 */
final class CharacterCsvUpdateOptions
{
    public const MODE_SELECTED = 'selected';
    public const MODE_ALL = 'all';
    public const MODE_NON_BLANK = 'non_blank';
    public const MODE_CREATE_ONLY = 'create_only';
    public const MODE_UPDATE_ONLY = 'update_only';

    public const MODES = [
        self::MODE_SELECTED => '更新する項目を選択',
        self::MODE_ALL => 'すべての項目を更新',
        self::MODE_NON_BLANK => 'CSVの空欄以外だけ更新',
        self::MODE_CREATE_ONLY => '新規登録のみ（既存キャラクターは変更しない）',
        self::MODE_UPDATE_ONLY => '既存キャラクターの更新のみ（新規登録しない）',
    ];

    public const BLANK_KEEP = 'keep';
    public const BLANK_CLEAR = 'clear';

    public const TAGS_REPLACE = 'replace';
    public const TAGS_APPEND = 'append';
    public const TAGS_DETACH = 'detach';

    public const TAG_MODES = [
        self::TAGS_REPLACE => 'CSVの内容で置き換える',
        self::TAGS_APPEND => 'CSVのタグを追加する（今のタグは残す）',
        self::TAGS_DETACH => 'CSVのタグを外す',
    ];

    /** タグ・作品の紐づけ（通常の項目とは別の扱い） */
    public const FIELD_TAGS = 'tags';
    public const FIELD_WORKS = 'works';

    /** 更新できる項目（グループ => [列名 => 表示名]） */
    public const FIELD_GROUPS = [
        'A. 基本情報' => [
            'name' => '名前',
            'name_kana' => '名前かな',
            'real_name' => '本名',
            'aliases' => '別名・愛称',
            'name_english' => '英語名',
            'voice_actors' => 'CV（声優）',
            'status' => '公開状態',
            'display_order' => '表示順',
        ],
        'B. プロフィール' => [
            'gender' => '性別',
            'age' => '年齢',
            'birthday' => '誕生日',
            'height' => '身長',
            'weight' => '体重',
            'blood_type' => '血液型',
            'birthplace' => '出身地',
            'species' => '種族',
        ],
        'C. 所属・立場' => [
            'affiliation' => '所属',
            'school_grade_class' => '学年・クラス',
            'occupation_position' => '職業・役職',
            'family_structure' => '家族構成',
        ],
        'D. 外見・性格' => [
            'appearance' => '外見',
            'personality' => '性格',
        ],
        'E. 口調・話し方' => [
            'first_person' => '一人称',
            'second_person' => '二人称',
            'basic_tone' => '基本の口調',
            'catchphrases' => '口癖',
            'distinctive_speech' => '特徴的な話し方',
            'tone_by_relationship' => '相手による口調の違い',
            'short_quote_examples' => 'セリフ例',
        ],
        'F. 能力・経歴' => [
            'abilities' => '能力・特技',
            'background' => '経歴',
            'story_activities' => '作中での活動',
        ],
        'G. 出典・ネタバレ' => [
            'source_title' => '出典タイトル',
            'source_url' => '出典URL',
            'source_type' => '出典の種類',
            'source_reliability' => '出典の信頼度',
            'source_checked_at' => '出典の確認日',
            'spoiler_level' => 'ネタバレ度',
        ],
        'H. SEO' => [
            'seo_title' => 'SEOタイトル',
            'seo_description' => 'SEO説明文',
            'seo_keywords' => 'SEOキーワード',
        ],
        'I. タグ' => [
            self::FIELD_TAGS => 'タグ',
        ],
        'J. 作品の紐づけ' => [
            self::FIELD_WORKS => '主作品・紐づけ作品',
        ],
    ];

    public function __construct(
        public readonly string $mode,
        public readonly array $updateFields,
        public readonly string $blankMode,
        public readonly string $tagMode,
    ) {
    }

    /** 画面の初期値：タグ・作品の紐づけ以外を更新 */
    public static function defaultFields(): array
    {
        return array_values(array_diff(self::allFields(), [self::FIELD_TAGS, self::FIELD_WORKS]));
    }

    public static function allFields(): array
    {
        return collect(self::FIELD_GROUPS)->flatMap(fn (array $f) => array_keys($f))->values()->all();
    }

    /** 更新設定なしで呼ばれたとき（従来どおり：すべて上書き・空欄はクリア・タグは置き換え） */
    public static function legacyDefaults(): self
    {
        return new self(self::MODE_ALL, [], self::BLANK_CLEAR, self::TAGS_REPLACE);
    }

    public static function fromArray(array $input): self
    {
        $mode = (string) ($input['update_mode'] ?? self::MODE_SELECTED);
        $mode = array_key_exists($mode, self::MODES) ? $mode : self::MODE_SELECTED;

        $blank = (string) ($input['blank_value_mode'] ?? self::BLANK_KEEP);
        $blank = in_array($blank, [self::BLANK_KEEP, self::BLANK_CLEAR], true) ? $blank : self::BLANK_KEEP;

        $tagMode = (string) ($input['tag_mode'] ?? self::TAGS_REPLACE);
        $tagMode = array_key_exists($tagMode, self::TAG_MODES) ? $tagMode : self::TAGS_REPLACE;

        $fields = collect($input['update_fields'] ?? [])
            ->filter(fn ($f) => is_string($f))
            ->intersect(self::allFields())
            ->values()
            ->all();

        return new self($mode, $fields, $blank, $tagMode);
    }

    public static function fromRequest(Request $request): self
    {
        return self::fromArray($request->only(['update_mode', 'update_fields', 'blank_value_mode', 'tag_mode']));
    }

    public function toArray(): array
    {
        return [
            'update_mode' => $this->mode,
            'update_fields' => $this->updateFields,
            'blank_value_mode' => $this->blankMode,
            'tag_mode' => $this->tagMode,
        ];
    }

    public function shouldCreate(): bool
    {
        return $this->mode !== self::MODE_UPDATE_ONLY;
    }

    public function shouldUpdate(): bool
    {
        return $this->mode !== self::MODE_CREATE_ONLY;
    }

    /** 既存キャラクターの更新で、この項目を書き換えるか */
    public function updates(string $field): bool
    {
        return in_array($this->mode, [self::MODE_ALL, self::MODE_NON_BLANK], true)
            || ($this->mode === self::MODE_SELECTED && in_array($field, $this->updateFields, true))
            || $this->mode === self::MODE_UPDATE_ONLY && in_array($field, $this->updateFields, true);
    }

    /** 既存キャラクターの更新で、空欄を書き込む（＝消す）か */
    public function clearsBlanks(): bool
    {
        return $this->mode !== self::MODE_NON_BLANK && $this->blankMode === self::BLANK_CLEAR;
    }
}
