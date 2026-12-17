<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * X（旧Twitter）API の接続情報（1行のみ使用）
 */
class XIntegration extends Model
{
    protected $fillable = [
        'client_id',
        'client_secret',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'x_user_id',
        'x_username',
        'connected_at',
        'connected_by',
        'updated_by',
    ];

    protected $casts = [
        'client_secret' => 'encrypted',
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'connected_at' => 'datetime',
    ];

    protected $hidden = ['client_secret', 'access_token', 'refresh_token'];

    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? new static();
    }

    public function isConfigured(): bool
    {
        return filled($this->client_id);
    }

    public function isConnected(): bool
    {
        return $this->isConfigured() && filled($this->access_token);
    }

    public function needsRefresh(): bool
    {
        return $this->token_expires_at === null || $this->token_expires_at->lte(now()->addMinutes(2));
    }

    public function clearTokens(): void
    {
        $this->forceFill([
            'access_token' => null,
            'refresh_token' => null,
            'token_expires_at' => null,
            'x_user_id' => null,
            'x_username' => null,
            'connected_at' => null,
            'connected_by' => null,
        ])->save();
    }

    public function connector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }
}
