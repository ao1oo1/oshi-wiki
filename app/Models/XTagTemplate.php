<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * X 投稿用の定型タグ
 */
class XTagTemplate extends Model
{
    public const POSITION_HEAD = 'head';
    public const POSITION_TAIL = 'tail';

    public const POSITIONS = [
        self::POSITION_HEAD => '見出しタグ（【お知らせ】の後ろに入る）',
        self::POSITION_TAIL => 'ハッシュタグ（最後の行に入る）',
    ];

    protected $fillable = ['position', 'text', 'is_default', 'sort_order', 'updated_by'];

    protected $casts = [
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE WHEN position = 'head' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** ハッシュタグ：空白区切りのタグ一覧（全角スペースも区切りとして扱う） */
    public function tokens(): array
    {
        return array_values(array_filter(preg_split('/[\s\x{3000}]+/u', trim($this->text)) ?: []));
    }
}
