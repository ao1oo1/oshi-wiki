<?php

namespace App\Support;

/**
 * タグの分類（種別・小分類・付けられる対象）の定義
 *
 * 種別と小分類は固定。DB には英字のキーを保存し、画面には日本語の表示名を出す。
 */
final class TagTaxonomy
{
    public const TYPE_GENRE = 'genre';
    public const TYPE_CHARACTER = 'character';
    public const TYPE_RELATIONSHIP = 'relationship';
    public const TYPE_META = 'meta';
    public const TYPE_OTHER = 'other';

    /** 種別 => 表示名（この順で表示） */
    public const TYPES = [
        self::TYPE_GENRE => 'ジャンル・作品の特徴',
        self::TYPE_CHARACTER => 'キャラクターの特徴',
        self::TYPE_RELATIONSHIP => '関係性',
        self::TYPE_META => '管理用',
        self::TYPE_OTHER => 'その他',
    ];

    /** 種別ごとの小分類 => 表示名 */
    public const SUBCATEGORIES = [
        self::TYPE_GENRE => [
            'setting' => '舞台・世界観',
            'theme' => '題材・テーマ',
            'mood' => '雰囲気・作風',
            'other' => 'その他',
        ],
        self::TYPE_CHARACTER => [
            'personality' => '性格・内面',
            'appearance' => '外見・容姿',
            'speech' => '口調・話し方',
            'attribute' => '属性・立場',
            'affiliation' => '所属・職業',
            'ability' => '能力・特技',
            'other' => 'その他',
        ],
        self::TYPE_RELATIONSHIP => [
            'romance' => '恋愛・好意',
            'family' => '家族・血縁',
            'friendship' => '友情・仲間',
            'hierarchy' => '主従・上下関係',
            'rivalry' => '対立・ライバル',
            'other' => 'その他',
        ],
        self::TYPE_META => [
            'data_status' => '登録情報の状態',
            'operation' => '運用・管理',
            'other' => 'その他',
        ],
        self::TYPE_OTHER => [],
    ];

    public const APPLIES_WORKS = 'works';
    public const APPLIES_CHARACTERS = 'characters';
    public const APPLIES_BOTH = 'both';

    /** 付けられる対象 => 表示名 */
    public const APPLIES_TO = [
        self::APPLIES_BOTH => '作品・キャラクターの両方',
        self::APPLIES_WORKS => '作品のみ',
        self::APPLIES_CHARACTERS => 'キャラクターのみ',
    ];

    /**
     * 以前の自由入力の値・日本語表記 → 種別（小文字・空白除去して照合）
     * どれにも当たらない値は other になる
     */
    private const TYPE_SYNONYMS = [
        'genre' => self::TYPE_GENRE, 'ジャンル' => self::TYPE_GENRE, 'work' => self::TYPE_GENRE,
        'works' => self::TYPE_GENRE, '作品' => self::TYPE_GENRE, '作品の特徴' => self::TYPE_GENRE,
        'ジャンル・作品の特徴' => self::TYPE_GENRE, '舞台' => self::TYPE_GENRE, '世界観' => self::TYPE_GENRE,

        'character' => self::TYPE_CHARACTER, 'characters' => self::TYPE_CHARACTER, 'chara' => self::TYPE_CHARACTER,
        'キャラ' => self::TYPE_CHARACTER, 'キャラクター' => self::TYPE_CHARACTER, 'キャラクターの特徴' => self::TYPE_CHARACTER,
        '属性' => self::TYPE_CHARACTER, '性格' => self::TYPE_CHARACTER, '所属' => self::TYPE_CHARACTER,
        '外見' => self::TYPE_CHARACTER, '口調' => self::TYPE_CHARACTER,

        'relationship' => self::TYPE_RELATIONSHIP, 'relationships' => self::TYPE_RELATIONSHIP, 'relation' => self::TYPE_RELATIONSHIP,
        '関係' => self::TYPE_RELATIONSHIP, '関係性' => self::TYPE_RELATIONSHIP, '関係性のタグ' => self::TYPE_RELATIONSHIP,
        'カップリング' => self::TYPE_RELATIONSHIP, 'cp' => self::TYPE_RELATIONSHIP, 'コンビ' => self::TYPE_RELATIONSHIP,

        'meta' => self::TYPE_META, 'メタ' => self::TYPE_META, '管理' => self::TYPE_META, '管理用' => self::TYPE_META,
        'system' => self::TYPE_META, 'システム' => self::TYPE_META,

        'other' => self::TYPE_OTHER, 'others' => self::TYPE_OTHER, 'その他' => self::TYPE_OTHER, 'general' => self::TYPE_OTHER,
        '一般' => self::TYPE_OTHER,
    ];

    /** 以前の値のうち、小分類まで決められるもの */
    private const SUBCATEGORY_HINTS = [
        '所属' => 'affiliation', '性格' => 'personality', '外見' => 'appearance', '口調' => 'speech', '属性' => 'attribute',
        '舞台' => 'setting', '世界観' => 'setting',
    ];

    public static function typeKeys(): array
    {
        return array_keys(self::TYPES);
    }

    public static function appliesToKeys(): array
    {
        return array_keys(self::APPLIES_TO);
    }

    public static function subcategoryKeys(string $type): array
    {
        return array_keys(self::SUBCATEGORIES[$type] ?? []);
    }

    public static function isType(?string $value): bool
    {
        return is_string($value) && array_key_exists($value, self::TYPES);
    }

    /** 入力値（英字キー・日本語・以前の値）を種別キーにする。判別できなければ null */
    public static function resolveType(?string $value): ?string
    {
        $key = self::normalizeKey($value);
        if ($key === '') {
            return null;
        }

        return self::TYPE_SYNONYMS[$key] ?? (self::isType($key) ? $key : null);
    }

    /** 判別できない値は other にする（データ移行用） */
    public static function resolveTypeOrOther(?string $value): string
    {
        return self::resolveType($value) ?? self::TYPE_OTHER;
    }

    /** 入力値（英字キー・日本語の表示名）を、その種別の小分類キーにする。判別できなければ null */
    public static function resolveSubcategory(string $type, ?string $value): ?string
    {
        $key = self::normalizeKey($value);
        if ($key === '') {
            return null;
        }
        foreach (self::SUBCATEGORIES[$type] ?? [] as $code => $label) {
            if ($key === self::normalizeKey($code) || $key === self::normalizeKey($label)) {
                return $code;
            }
        }

        return null;
    }

    public static function subcategoryHintFor(?string $legacyValue, string $type): ?string
    {
        $hint = self::SUBCATEGORY_HINTS[self::normalizeKey($legacyValue)] ?? null;

        return $hint !== null && array_key_exists($hint, self::SUBCATEGORIES[$type] ?? []) ? $hint : null;
    }

    public static function resolveAppliesTo(?string $value): ?string
    {
        $key = self::normalizeKey($value);
        if ($key === '') {
            return null;
        }
        $map = [
            'both' => self::APPLIES_BOTH, '両方' => self::APPLIES_BOTH, '作品・キャラクターの両方' => self::APPLIES_BOTH,
            'works' => self::APPLIES_WORKS, 'work' => self::APPLIES_WORKS, '作品' => self::APPLIES_WORKS, '作品のみ' => self::APPLIES_WORKS,
            'characters' => self::APPLIES_CHARACTERS, 'character' => self::APPLIES_CHARACTERS, 'キャラクター' => self::APPLIES_CHARACTERS,
            'キャラクターのみ' => self::APPLIES_CHARACTERS, 'キャラ' => self::APPLIES_CHARACTERS,
        ];

        return $map[$key] ?? null;
    }

    /** 新しく作るタグの、付けられる対象の初期値 */
    public static function defaultAppliesTo(string $type): string
    {
        return in_array($type, [self::TYPE_CHARACTER, self::TYPE_RELATIONSHIP], true)
            ? self::APPLIES_CHARACTERS
            : self::APPLIES_BOTH;
    }

    public static function typeLabel(?string $type): string
    {
        return self::TYPES[$type] ?? self::TYPES[self::TYPE_OTHER];
    }

    public static function subcategoryLabel(?string $type, ?string $subcategory): ?string
    {
        return $subcategory ? (self::SUBCATEGORIES[$type][$subcategory] ?? null) : null;
    }

    public static function appliesToLabel(?string $appliesTo): string
    {
        return self::APPLIES_TO[$appliesTo] ?? self::APPLIES_TO[self::APPLIES_BOTH];
    }

    /** 別名・表記ゆれ：改行・読点・カンマ区切りを配列に */
    public static function splitAliases(?string $aliases): array
    {
        $items = preg_split('/[\r\n,、，]+/u', (string) $aliases) ?: [];

        return array_values(array_unique(array_filter(array_map(
            fn ($v) => trim(preg_replace('/[\s\x{3000}]+/u', ' ', $v)),
            $items
        ), fn ($v) => $v !== '')));
    }

    private static function normalizeKey(?string $value): string
    {
        $value = mb_convert_kana(trim((string) $value), 'as');

        return mb_strtolower(preg_replace('/[\s\x{3000}_\-]+/u', '', $value));
    }
}
