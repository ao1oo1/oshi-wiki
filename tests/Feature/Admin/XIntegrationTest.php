<?php

namespace Tests\Feature\Admin;

use App\Models\HomeNews;
use App\Models\Role;
use App\Models\User;
use App\Models\XIntegration;
use App\Models\XPost;
use App\Services\X\XApiClient;
use App\Support\XText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class XIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://oshi-wiki.com']);
        Http::preventStrayRequests(); // 実際の X には一切接続しない
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->refresh();
    }

    private function staff(): User
    {
        $role = Role::query()->firstOrCreate(['name' => User::ROLE_STAFF], ['label' => 'スタッフ', 'description' => '']);

        return User::factory()->create(['role_id' => $role->id, 'is_super_admin' => false, 'status' => 'active']);
    }

    private function connected(array $overrides = []): XIntegration
    {
        return XIntegration::query()->create($overrides + [
            'client_id' => 'client-abc',
            'client_secret' => 'secret-xyz',
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'token_expires_at' => now()->addHour(),
            'x_user_id' => '123',
            'x_username' => 'oshi_wiki',
            'connected_at' => now(),
        ]);
    }

    public function test_only_super_admin_can_use_x_features(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->put(route('admin.home.x.settings'), ['client_id' => 'a'])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.home.x.connect'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.home.x.callback'))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.home.x.post'), ['text' => 'x'])->assertForbidden();
    }

    public function test_settings_are_saved_encrypted_and_news_tab_renders(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('admin.home.index', ['tab' => 'news']))
            ->assertOk()->assertSee('X（旧Twitter）連携')->assertSee('未設定')
            ->assertSee('https://oshi-wiki.com/admin/home/x/callback');

        $this->actingAs($admin)->put(route('admin.home.x.settings'), [
            'client_id' => 'client-abc', 'client_secret' => 'secret-xyz',
        ])->assertRedirect(route('admin.home.index', ['tab' => 'news']));

        $x = XIntegration::current();
        $this->assertSame('client-abc', $x->client_id);
        $this->assertSame('secret-xyz', $x->client_secret);
        $raw = DB::table('x_integrations')->value('client_secret');
        $this->assertNotSame('secret-xyz', $raw, 'シークレットは暗号化して保存する');

        // シークレット空欄で保存しても、保存済みの値は消えない
        $this->actingAs($admin)->put(route('admin.home.x.settings'), ['client_id' => 'client-abc', 'client_secret' => '']);
        $this->assertSame('secret-xyz', XIntegration::current()->client_secret);

        $html = $this->actingAs($admin)->get(route('admin.home.index', ['tab' => 'news']))->getContent();
        $this->assertStringNotContainsString('secret-xyz', $html, 'シークレットは画面に出さない');
        $this->assertStringContainsString('Xと接続する', $html);
    }

    public function test_connect_redirects_to_x_with_pkce_and_callback_stores_tokens(): void
    {
        $admin = $this->superAdmin();
        XIntegration::query()->create(['client_id' => 'client-abc', 'client_secret' => 'secret-xyz']);

        $response = $this->actingAs($admin)->post(route('admin.home.x.connect'));
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://x.com/i/oauth2/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame('client-abc', $q['client_id']);
        $this->assertSame('https://oshi-wiki.com/admin/home/x/callback', $q['redirect_uri']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertStringContainsString('tweet.write', $q['scope']);
        $this->assertStringContainsString('offline.access', $q['scope']);

        $saved = session('x_oauth');
        $this->assertSame(XApiClient::challengeFor($saved['verifier']), $q['code_challenge']);

        Http::fake([
            'api.x.com/2/oauth2/token' => Http::response([
                'token_type' => 'bearer', 'expires_in' => 7200,
                'access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'scope' => 'tweet.write',
            ]),
            'api.x.com/2/users/me' => Http::response(['data' => ['id' => '999', 'username' => 'oshi_wiki', 'name' => 'Oshi-Wiki']]),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.home.x.callback', ['state' => $q['state'], 'code' => 'auth-code']))
            ->assertRedirect(route('admin.home.index', ['tab' => 'news']))
            ->assertSessionHas('success');

        $x = XIntegration::current();
        $this->assertTrue($x->isConnected());
        $this->assertSame('oshi_wiki', $x->x_username);
        $this->assertSame('new-access', $x->access_token);
        $this->assertSame('new-refresh', $x->refresh_token);

        Http::assertSent(function (HttpRequest $req) use ($saved) {
            return $req->url() === XApiClient::TOKEN_URL
                && $req['grant_type'] === 'authorization_code'
                && $req['code'] === 'auth-code'
                && $req['code_verifier'] === $saved['verifier']
                && str_starts_with($req->header('Authorization')[0] ?? '', 'Basic ');
        });
    }

    public function test_callback_rejects_wrong_state(): void
    {
        $admin = $this->superAdmin();
        XIntegration::query()->create(['client_id' => 'client-abc']);
        $this->actingAs($admin)->post(route('admin.home.x.connect'));

        $this->actingAs($admin)
            ->get(route('admin.home.x.callback', ['state' => 'wrong', 'code' => 'c']))
            ->assertSessionHasErrors('x');

        $this->assertFalse(XIntegration::current()->isConnected());
        Http::assertNothingSent();
    }

    public function test_post_via_api_logs_history_and_shows_badge(): void
    {
        $admin = $this->superAdmin();
        $this->connected();
        $news = HomeNews::query()->create(['display_date' => '2026-12-17', 'body' => '新機能を追加しました', 'link_url' => '/about', 'is_visible' => true]);

        Http::fake(['api.x.com/2/tweets' => Http::response(['data' => ['id' => '18000000000000001', 'text' => 'x']], 201)]);

        $text = "【お知らせ】新機能を追加しました\nhttps://oshi-wiki.com/about";
        $this->actingAs($admin)->post(route('admin.home.x.post'), [
            'text' => $text, 'home_news_id' => $news->id, 'confirm_cost' => 1,
        ])->assertRedirect(route('admin.home.index', ['tab' => 'news']))->assertSessionHas('x_posted_url');

        Http::assertSent(fn (HttpRequest $req) => $req->url() === XApiClient::POSTS_URL
            && $req['text'] === $text
            && ($req->header('Authorization')[0] ?? '') === 'Bearer access-1');

        $post = XPost::query()->sole();
        $this->assertSame('posted', $post->status);
        $this->assertTrue($post->has_url);
        $this->assertSame(XText::COST_WITH_URL, $post->estimated_cost_usd);
        $this->assertSame('https://x.com/oshi_wiki/status/18000000000000001', $post->postUrl());

        $this->actingAs($admin)->get(route('admin.home.index', ['tab' => 'news']))
            ->assertSee('X投稿済み')->assertSee('接続中：@oshi_wiki');
    }

    public function test_expired_token_is_refreshed_before_posting(): void
    {
        $admin = $this->superAdmin();
        $this->connected(['token_expires_at' => now()->subMinute()]);

        Http::fake([
            'api.x.com/2/oauth2/token' => Http::response(['access_token' => 'access-2', 'refresh_token' => 'refresh-2', 'expires_in' => 7200]),
            'api.x.com/2/tweets' => Http::response(['data' => ['id' => '42']], 201),
        ]);

        $this->actingAs($admin)->post(route('admin.home.x.post'), ['text' => 'テスト投稿', 'confirm_cost' => 1])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (HttpRequest $req) => $req->url() === XApiClient::TOKEN_URL && $req['grant_type'] === 'refresh_token' && $req['refresh_token'] === 'refresh-1');
        Http::assertSent(fn (HttpRequest $req) => $req->url() === XApiClient::POSTS_URL && ($req->header('Authorization')[0] ?? '') === 'Bearer access-2');
        $this->assertSame('refresh-2', XIntegration::current()->refresh_token);
    }

    public function test_api_errors_are_shown_in_japanese_and_logged(): void
    {
        $admin = $this->superAdmin();
        $this->connected();

        Http::fake(['api.x.com/2/tweets' => Http::response(['title' => 'Payment Required', 'detail' => 'Your account has insufficient credits'], 402)]);

        $this->actingAs($admin)->post(route('admin.home.x.post'), ['text' => 'テスト', 'confirm_cost' => 1])
            ->assertSessionHasErrors(['x' => 'X APIのクレジットが不足しているか、利用上限に達しています。X Developer Console でクレジット残高と上限を確認してください。']);

        $this->assertSame('failed', XPost::query()->sole()->status);
    }

    public function test_post_requires_cost_confirmation_and_length_limit(): void
    {
        $admin = $this->superAdmin();
        $this->connected();

        $this->actingAs($admin)->post(route('admin.home.x.post'), ['text' => 'テスト'])
            ->assertSessionHasErrors('confirm_cost');
        $this->actingAs($admin)->post(route('admin.home.x.post'), ['text' => str_repeat('あ', 141), 'confirm_cost' => 1])
            ->assertSessionHasErrors('text');

        Http::assertNothingSent();
        $this->assertSame(0, XPost::count());
    }

    public function test_disconnect_revokes_and_clears_tokens(): void
    {
        $admin = $this->superAdmin();
        $this->connected();
        Http::fake(['api.x.com/2/oauth2/revoke' => Http::response(['revoked' => true])]);

        $this->actingAs($admin)->delete(route('admin.home.x.disconnect'))->assertSessionHas('success');

        $x = XIntegration::current();
        $this->assertFalse($x->isConnected());
        $this->assertSame('client-abc', $x->client_id, '設定（Client ID）は残す');
        Http::assertSent(fn (HttpRequest $req) => $req->url() === XApiClient::REVOKE_URL);
    }

    public function test_compose_screen_prefills_text_and_free_intent(): void
    {
        $admin = $this->superAdmin();
        $news = HomeNews::query()->create(['display_date' => '2026-12-17', 'body' => 'ピックアップを追加しました', 'link_url' => '/', 'is_visible' => true]);

        $this->actingAs($admin)->get(route('admin.home.index', ['tab' => 'news', 'x' => $news->id]))
            ->assertOk()
            ->assertSee('【お知らせ】ピックアップを追加しました')
            ->assertSee('https://oshi-wiki.com/')
            ->assertSee('Xの投稿画面を開く')
            ->assertSee('上の「X（旧Twitter）連携」で接続してください');

        $this->assertSame('https://x.com/intent/post?text=%E3%81%82%20b', XText::intentUrl('あ b'));
    }

    public function test_weighted_length_follows_x_rules(): void
    {
        $this->assertSame(3, XText::weightedLength('abc'));
        $this->assertSame(4, XText::weightedLength('あい'));
        $this->assertSame(23, XText::weightedLength('https://oshi-wiki.com/works/very-long-path-name-here'));
        $this->assertSame(280, XText::weightedLength(str_repeat('あ', 140)));
        $this->assertTrue(XText::containsUrl('見てね oshi-wiki.com'));
        $this->assertFalse(XText::containsUrl('URLなしのお知らせ'));
    }
}
