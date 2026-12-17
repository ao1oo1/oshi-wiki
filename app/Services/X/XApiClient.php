<?php

namespace App\Services\X;

use App\Models\XIntegration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * X API v2（OAuth 2.0 Authorization Code + PKCE）クライアント
 */
class XApiClient
{
    public const AUTHORIZE_URL = 'https://x.com/i/oauth2/authorize';
    public const TOKEN_URL = 'https://api.x.com/2/oauth2/token';
    public const REVOKE_URL = 'https://api.x.com/2/oauth2/revoke';
    public const ME_URL = 'https://api.x.com/2/users/me';
    public const POSTS_URL = 'https://api.x.com/2/tweets';
    public const SCOPES = ['tweet.read', 'tweet.write', 'users.read', 'offline.access'];

    public static function callbackUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/home/x/callback';
    }

    /** PKCE の code_verifier を作る（43〜128文字） */
    public static function makeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    public static function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public function authorizeUrl(XIntegration $x, string $state, string $verifier): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $x->client_id,
            'redirect_uri' => self::callbackUrl(),
            'scope' => implode(' ', self::SCOPES),
            'state' => $state,
            'code_challenge' => self::challengeFor($verifier),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** 認可コードをトークンに交換し、接続アカウント情報とともに保存する */
    public function connect(XIntegration $x, string $code, string $verifier, ?int $userId): XIntegration
    {
        $tokens = $this->tokenRequest($x, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::callbackUrl(),
            'code_verifier' => $verifier,
        ]);
        $this->storeTokens($x, $tokens);

        $me = $this->send(fn () => $this->authorized($x)->get(self::ME_URL), 'アカウント情報の取得');
        $x->forceFill([
            'x_user_id' => (string) data_get($me, 'data.id'),
            'x_username' => (string) data_get($me, 'data.username'),
            'connected_at' => now(),
            'connected_by' => $userId,
        ])->save();

        return $x;
    }

    /** 投稿する。成功時は投稿IDを返す */
    public function createPost(XIntegration $x, string $text): string
    {
        $this->ensureFreshToken($x);

        $json = $this->send(
            fn () => $this->authorized($x)->asJson()->post(self::POSTS_URL, ['text' => $text]),
            '投稿'
        );

        $id = (string) data_get($json, 'data.id');
        if ($id === '') {
            throw new XApiException('投稿の結果を確認できませんでした。Xで投稿されているか確認してください。');
        }

        return $id;
    }

    /** 接続解除（X 側のトークン無効化は失敗しても続行） */
    public function disconnect(XIntegration $x): void
    {
        $token = $x->refresh_token ?: $x->access_token;
        if ($token) {
            try {
                $this->client($x)->asForm()->post(self::REVOKE_URL, array_filter([
                    'token' => $token,
                    'token_type_hint' => $x->refresh_token ? 'refresh_token' : 'access_token',
                    'client_id' => $x->client_secret ? null : $x->client_id,
                ]));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $x->clearTokens();
    }

    public function ensureFreshToken(XIntegration $x): void
    {
        if (! $x->isConnected()) {
            throw new XApiException('Xと接続されていません。「Xと接続する」から接続してください。', needsReconnect: true);
        }
        if (! $x->needsRefresh()) {
            return;
        }
        if (! $x->refresh_token) {
            throw new XApiException('接続の有効期限が切れました。もう一度「Xと接続する」から接続してください。', needsReconnect: true);
        }

        // 同時実行でリフレッシュトークンを二重に使わないようロック
        Cache::lock('x-api-token-refresh', 20)->block(10, function () use ($x): void {
            $x->refresh();
            if (! $x->needsRefresh()) {
                return;
            }
            $tokens = $this->tokenRequest($x, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $x->refresh_token,
            ]);
            $this->storeTokens($x, $tokens);
        });
    }

    // ---------------------------------------------------------------

    private function storeTokens(XIntegration $x, array $tokens): void
    {
        $x->forceFill([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $x->refresh_token,
            'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 7200)),
        ])->save();
    }

    private function tokenRequest(XIntegration $x, array $params): array
    {
        if (! $x->client_secret) {
            $params['client_id'] = $x->client_id; // パブリッククライアント
        }

        $json = $this->send(fn () => $this->client($x)->asForm()->post(self::TOKEN_URL, $params), '認証');

        if (! is_string($json['access_token'] ?? null)) {
            throw new XApiException('Xからアクセストークンを受け取れませんでした。', detail: json_encode($json));
        }

        return $json;
    }

    private function client(XIntegration $x): PendingRequest
    {
        $request = Http::timeout(20)->connectTimeout(10)->acceptJson()
            ->withUserAgent('OshiWiki/1.0 (+'.config('app.url').')');

        return $x->client_secret
            ? $request->withBasicAuth((string) $x->client_id, (string) $x->client_secret) // 機密クライアント
            : $request;
    }

    private function authorized(XIntegration $x): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(10)->acceptJson()
            ->withUserAgent('OshiWiki/1.0 (+'.config('app.url').')')
            ->withToken((string) $x->access_token);
    }

    /** リクエストを送り、エラーを分かりやすい日本語の例外にする */
    private function send(callable $request, string $action): array
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException $e) {
            throw new XApiException("Xに接続できませんでした（{$action}）。時間をおいて再度お試しください。", detail: $e->getMessage());
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $status = $response->status();
        $body = (string) $response->body();
        $detail = Str::limit($body, 500);
        $lower = Str::lower($body);

        [$message, $reconnect] = match (true) {
            $status === 401, str_contains($lower, 'invalid_grant'), str_contains($lower, 'invalid_token') =>
                ['Xとの接続が無効になりました。もう一度「Xと接続する」から接続してください。', true],
            str_contains($lower, 'unauthorized_client'), str_contains($lower, 'invalid_client') =>
                ['Client ID / Client Secret が正しくないか、Xの開発者設定（コールバックURL・権限）が合っていません。', false],
            $status === 402, str_contains($lower, 'credit'), str_contains($lower, 'spend') =>
                ['X APIのクレジットが不足しているか、利用上限に達しています。X Developer Console でクレジット残高と上限を確認してください。', false],
            str_contains($lower, 'duplicate') =>
                ['同じ内容がすでに投稿されています。文章を少し変えてから投稿してください。', false],
            $status === 429 =>
                ['短時間に投稿しすぎたため、Xに一時的に制限されています。15分ほど待ってから再度お試しください。', false],
            $status === 403 =>
                ['Xに投稿を拒否されました。アプリの権限が「Read and write」になっているか確認し、変更した場合は接続し直してください。', false],
            default => ["Xでエラーが発生しました（{$action}・HTTP {$status}）。", false],
        };

        throw new XApiException($message, $status, $detail, $reconnect);
    }
}
