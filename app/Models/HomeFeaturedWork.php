<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeFeaturedWork extends Model
{
    public const SECTION_POPULAR = 'popular';
    public const SECTION_PICKUP = 'pickup';

    /** 区分 => 表示名 */
    public const SECTIONS = [
        self::SECTION_POPULAR => '人気作品',
        self::SECTION_PICKUP => 'ピックアップ',
    ];

    /** トップページに表示する最大件数 */
    public const DISPLAY_LIMIT = 10;

    protected $fillable = [
        'section',
        'work_id',
        'sort_order',
        'is_visible',
        'updated_by',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_visible' => 'boolean',
    ];

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
