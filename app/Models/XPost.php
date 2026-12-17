<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * X への投稿履歴（API 経由）
 */
class XPost extends Model
{
    public const STATUS_POSTED = 'posted';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'home_news_id',
        'text',
        'has_url',
        'status',
        'x_post_id',
        'x_username',
        'error_message',
        'estimated_cost_usd',
        'posted_by',
    ];

    protected $casts = [
        'has_url' => 'boolean',
        'estimated_cost_usd' => 'float',
    ];

    public function news(): BelongsTo
    {
        return $this->belongsTo(HomeNews::class, 'home_news_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function postUrl(): ?string
    {
        if (! $this->x_post_id) {
            return null;
        }

        return 'https://x.com/'.($this->x_username ?: 'i/web').'/status/'.$this->x_post_id;
    }
}
