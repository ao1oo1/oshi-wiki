<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomeNews;
use App\Models\XIntegration;
use App\Models\XPost;
use App\Models\XTagTemplate;
use App\Services\X\XApiClient;
use App\Services\X\XApiException;
use App\Support\XText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 管理画面「トップページ管理 > NEWS」の X（旧Twitter）連携（最高管理者のみ）
 *
 * - 接続設定（Client ID / Client Secret）の保存
 * - OAuth 2.0（PKCE）で X にログインして接続 / 接続解除
 * - NEWS の内容を API で投稿（従量課金）
 */
class XIntegrationController extends Controller
{
    private const SESSION_KEY = 'x_oauth';

    public function __construct(private readonly XApiClient $client)
    {
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-:.]+$/'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'clear_secret' => ['nullable', 'boolean'],
        ], [
            'client_id.required' => 'Client ID を入力してください。',
            'client_id.regex' => 'Client ID に使えない文字が含まれています。コピーし直してください。',
        ]);

        $x = XIntegration::current();
        $clientChanged = $x->exists && $x->client_id !== trim($data['client_id']);

        $x->client_id = trim($data['client_id']);
        if ($request->boolean('clear_secret')) {
            $x->client_secret = null;
        } elseif (filled($data['client_secret'] ?? null)) {
            $x->client_secret = trim($data['client_secret']);
        }
        $x->updated_by = $request->user()->id;
        $x->save();

        if ($clientChanged && $x->isConnected()) {
            $x->clearTokens(); // 別アプリに切り替えたら、接続はやり直し
        }

        return $this->backToNews()->with('success', 'X連携の設定を保存しました。続けて「Xと接続する」を押してください。');
    }

    /** X のログイン・許可画面へ移動する */
    public function connect(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $x = XIntegration::current();
        if (! $x->isConfigured()) {
            return $this->backToNews()->withErrors(['x' => '先に Client ID を保存してください。']);
        }

        $state = Str::random(40);
        $verifier = XApiClient::makeVerifier();
        $request->session()->put(self::SESSION_KEY, [
            'state' => $state,
            'verifier' => $verifier,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away($this->client->authorizeUrl($x, $state, $verifier));
    }

    /** X で許可したあとに戻ってくる先 */
    public function callback(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $saved = $request->session()->pull(self::SESSION_KEY);

        if ($request->filled('error')) {
            return $this->backToNews()->withErrors(['x' => 'Xとの接続がキャンセルされました。']);
        }

        if (! is_array($saved)
            || ($saved['expires_at'] ?? 0) < now()->timestamp
            || ! hash_equals((string) ($saved['state'] ?? ''), (string) $request->query('state'))
            || ! $request->filled('code')) {
            return $this->backToNews()->withErrors(['x' => '接続の確認に失敗しました。もう一度「Xと接続する」からやり直してください。']);
        }

        try {
            $x = $this->client->connect(
                XIntegration::current(),
                (string) $request->query('code'),
                (string) $saved['verifier'],
                $request->user()->id
            );
        } catch (XApiException $e) {
            report($e);

            return $this->backToNews()->withErrors(['x' => $e->getMessage()]);
        }

        return $this->backToNews()->with('success', 'Xと接続しました（@'.$x->x_username.'）。');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $this->client->disconnect(XIntegration::current());

        return $this->backToNews()->with('success', 'Xとの接続を解除しました。');
    }

    /** API で投稿する */
    public function post(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'home_news_id' => ['nullable', 'integer', 'exists:home_news,id'],
            'confirm_cost' => ['accepted'],
        ], [
            'text.required' => '投稿する文章を入力してください。',
            'confirm_cost.accepted' => '料金を確認のうえ、チェックを入れてください。',
        ]);

        $text = trim(str_replace("\r\n", "\n", $data['text']));
        $newsId = $data['home_news_id'] ?? null;
        $back = $this->backToCompose($newsId)->withInput();

        if (XText::weightedLength($text) > XText::MAX_WEIGHTED_LENGTH) {
            return $back->withErrors(['text' => '文字数が多すぎます（Xの上限：全角140文字／半角280文字。URLは23文字として数えます）。']);
        }

        $x = XIntegration::current();
        $log = [
            'home_news_id' => $newsId,
            'text' => $text,
            'has_url' => XText::containsUrl($text),
            'estimated_cost_usd' => XText::estimatedCost($text),
            'x_username' => $x->x_username,
            'posted_by' => $request->user()->id,
        ];

        try {
            $postId = $this->client->createPost($x, $text);
        } catch (XApiException $e) {
            XPost::query()->create($log + [
                'status' => XPost::STATUS_FAILED,
                'error_message' => Str::limit($e->getMessage().($e->detail ? ' / '.$e->detail : ''), 1000),
                'estimated_cost_usd' => 0,
            ]);
            report($e);

            return $back->withErrors(['x' => $e->getMessage()]);
        }

        $xPost = XPost::query()->create($log + [
            'status' => XPost::STATUS_POSTED,
            'x_post_id' => $postId,
            'x_username' => $x->fresh()?->x_username ?? $x->x_username,
        ]);

        return $this->backToNews()
            ->with('success', 'Xに投稿しました。')
            ->with('x_posted_url', $xPost->postUrl());
    }

    // ---------------------------------------------------------------
    // 定型タグ
    // ---------------------------------------------------------------

    public function storeTag(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $this->validatedTag($request);
        XTagTemplate::query()->create($data + [
            'sort_order' => (int) XTagTemplate::query()->where('position', $data['position'])->max('sort_order') + 1,
            'updated_by' => $request->user()->id,
        ]);

        return $this->backToTags()->with('success', '定型タグ「'.$data['text'].'」を追加しました。');
    }

    public function updateTag(Request $request, XTagTemplate $tag): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $this->validatedTag($request, $tag);
        if ($data['position'] !== $tag->position) {
            $data['sort_order'] = (int) XTagTemplate::query()->where('position', $data['position'])->max('sort_order') + 1;
        }
        $tag->update($data + ['updated_by' => $request->user()->id]);

        return $this->backToTags()->with('success', '定型タグを更新しました。');
    }

    public function moveTag(Request $request, XTagTemplate $tag): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        DB::transaction(function () use ($tag, $request): void {
            $items = XTagTemplate::query()->where('position', $tag->position)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();
            $index = $items->search(fn ($item) => $item->id === $tag->id);
            $target = $request->input('direction') === 'up' ? $index - 1 : $index + 1;
            if ($index === false || $target < 0 || $target >= $items->count()) {
                return;
            }
            $ordered = $items->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];
            foreach (array_values($ordered) as $position => $item) {
                if ($item->sort_order !== $position + 1) {
                    $item->forceFill(['sort_order' => $position + 1])->save();
                }
            }
        });

        return $this->backToTags();
    }

    public function destroyTag(Request $request, XTagTemplate $tag): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $text = $tag->text;
        $tag->delete();

        return $this->backToTags()->with('success', '定型タグ「'.$text.'」を削除しました。');
    }

    /**
     * @return array{position:string, text:string, is_default:bool}
     */
    private function validatedTag(Request $request, ?XTagTemplate $current = null): array
    {
        $data = $request->validate([
            'position' => ['required', Rule::in(array_keys(XTagTemplate::POSITIONS))],
            'text' => ['required', 'string', 'max:200'],
        ], [
            'text.required' => 'タグを入力してください。',
        ]);

        $text = self::normalizeTagText($data['position'], $data['text']);

        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'タグを入力してください。']);
        }
        if (mb_strlen($text) > 100) {
            throw ValidationException::withMessages(['text' => 'タグは100文字以内で入力してください。']);
        }
        $duplicate = XTagTemplate::query()
            ->where('position', $data['position'])
            ->where('text', $text)
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['text' => '同じ定型タグがすでに登録されています。']);
        }

        return [
            'position' => $data['position'],
            'text' => $text,
            'is_default' => $request->boolean('is_default'),
        ];
    }

    /**
     * 見出しタグ：空白を除いて1語に。ハッシュタグ：空白区切りで、各語を「#」始まりにそろえる（全角＃も半角に）
     */
    public static function normalizeTagText(string $position, string $text): string
    {
        $tokens = preg_split('/[\s\x{3000}]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($position !== XTagTemplate::POSITION_TAIL) {
            return implode('', $tokens);
        }

        $tags = [];
        foreach ($tokens as $token) {
            $word = preg_replace('/^[#＃]+/u', '', $token);
            if ($word !== '') {
                $tags[] = '#'.$word;
            }
        }

        return implode(' ', array_values(array_unique($tags)));
    }

    // ---------------------------------------------------------------

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
    }

    private function backToTags(): RedirectResponse
    {
        return redirect()->to(route('admin.home.index', ['tab' => 'news']).'#x-tags');
    }

    private function backToNews(): RedirectResponse
    {
        return redirect()->route('admin.home.index', ['tab' => 'news']);
    }

    private function backToCompose(?int $newsId): RedirectResponse
    {
        return redirect()->route('admin.home.index', array_filter([
            'tab' => 'news',
            'x' => $newsId ?? 'new',
        ]));
    }

    /** NEWS から X 投稿文の初期値を作る */
    public static function defaultTextFor(?HomeNews $news, bool $withLink = true): string
    {
        if (! $news) {
            return '';
        }
        $lines = ['【お知らせ】'.$news->body];
        if ($withLink) {
            $lines[] = $news->absoluteLinkUrl() ?? rtrim((string) config('app.url'), '/').'/';
        }

        return implode("\n", $lines);
    }
}
