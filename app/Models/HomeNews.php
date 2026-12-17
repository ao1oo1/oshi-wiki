<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HomeNews extends Model
{
    /** トップページに表示する件数 */
    public const DISPLAY_LIMIT = 3;

    /** 本文の最大文字数 */
    public const BODY_MAX = 200;

    protected $table = 'home_news';

    protected $fillable = [
        'display_date',
        'body',
        'link_url',
        'is_visible',
        'updated_by',
    ];

    protected $casts = [
        'display_date' => 'date',
        'is_visible' => 'boolean',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function xPosts(): HasMany
    {
        return $this->hasMany(XPost::class, 'home_news_id');
    }

    /** トップページ等で使う、リンク先の絶対URL（リンク無しなら null） */
    public function absoluteLinkUrl(): ?string
    {
        if (! filled($this->link_url)) {
            return null;
        }

        return str_starts_with($this->link_url, '/')
            ? rtrim((string) config('app.url'), '/').$this->link_url
            : $this->link_url;
    }

    /** リンク先が外部サイトか */
    public function isExternalLink(): bool
    {
        return is_string($this->link_url) && str_starts_with($this->link_url, 'https://')
            && ! str_starts_with($this->link_url, rtrim((string) config('app.url'), '/').'/');
    }
}
