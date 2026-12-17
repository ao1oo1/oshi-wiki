<?php

namespace Tests\Feature\Admin;

use App\Models\ContentViewDailyStat;
use App\Models\HomeFeaturedWork;
use App\Models\HomeNews;
use App\Models\Role;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeContentCmsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->refresh();
    }

    private function staff(): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => User::ROLE_STAFF],
            ['label' => 'スタッフ', 'description' => '情報入力スタッフ']
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'is_super_admin' => false,
            'status' => 'active',
        ]);
    }

    private function work(string $title, string $status = 'published'): Work
    {
        return Work::factory()->create(['title' => $title, 'status' => $status]);
    }

    // ---------------- 権限 ----------------

    public function test_only_super_admin_can_open_home_cms(): void
    {
        $this->actingAs($this->staff())->get(route('admin.home.index'))->assertForbidden();
        $this->actingAs($this->staff())
            ->post(route('admin.home.news.store'), ['display_date' => '2026-12-16', 'body' => 'x', 'is_visible' => 1])
            ->assertForbidden();

        $this->actingAs($this->superAdmin())->get(route('admin.home.index'))->assertOk()->assertSee('トップページ管理');
        foreach (['popular', 'pickup', 'news'] as $tab) {
            $this->actingAs($this->superAdmin())->get(route('admin.home.index', ['tab' => $tab]))->assertOk();
        }
    }

    public function test_menu_link_is_shown_only_to_super_admin(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.dashboard'))->assertSee(route('admin.home.index'), false);
        $this->actingAs($this->staff())->get(route('admin.dashboard'))->assertDontSee(route('admin.home.index'), false);
    }

    // ---------------- 人気作品・ピックアップ ----------------

    public function test_add_move_toggle_and_remove_pickup_works(): void
    {
        $admin = $this->superAdmin();
        $a = $this->work('作品A');
        $b = $this->work('作品B');

        $this->actingAs($admin)
            ->post(route('admin.home.works.store'), ['section' => 'pickup', 'work' => '作品A [#'.$a->id.']'])
            ->assertRedirect(route('admin.home.index', ['tab' => 'pickup']));
        $this->actingAs($admin)
            ->post(route('admin.home.works.store'), ['section' => 'pickup', 'work' => '作品B']); // 完全一致でも可

        $this->assertSame(
            [$a->id, $b->id],
            HomeFeaturedWork::where('section', 'pickup')->orderBy('sort_order')->pluck('work_id')->all()
        );

        // 重複登録は不可
        $this->actingAs($admin)
            ->post(route('admin.home.works.store'), ['section' => 'pickup', 'work' => '作品A [#'.$a->id.']'])
            ->assertSessionHasErrors('work');
        $this->assertSame(2, HomeFeaturedWork::count());

        // 並び替え：B を上へ
        $itemB = HomeFeaturedWork::where('work_id', $b->id)->first();
        $this->actingAs($admin)->patch(route('admin.home.works.move', $itemB), ['direction' => 'up']);
        $this->assertSame(
            [$b->id, $a->id],
            HomeFeaturedWork::where('section', 'pickup')->orderBy('sort_order')->pluck('work_id')->all()
        );

        // 非表示
        $this->actingAs($admin)->patch(route('admin.home.works.toggle', $itemB));
        $this->assertFalse($itemB->fresh()->is_visible);

        // 外す
        $this->actingAs($admin)->delete(route('admin.home.works.destroy', $itemB));
        $this->assertDatabaseMissing('home_featured_works', ['id' => $itemB->id]);
    }

    public function test_unknown_or_unpublished_work_cannot_be_added(): void
    {
        $draft = $this->work('下書き作品', 'draft');

        $this->actingAs($this->superAdmin())
            ->post(route('admin.home.works.store'), ['section' => 'popular', 'work' => '下書き作品 [#'.$draft->id.']'])
            ->assertSessionHasErrors('work');
        $this->actingAs($this->superAdmin())
            ->post(route('admin.home.works.store'), ['section' => 'popular', 'work' => '存在しない作品'])
            ->assertSessionHasErrors('work');

        $this->assertSame(0, HomeFeaturedWork::count());
    }

    public function test_home_shows_manual_popular_and_pickup_in_order(): void
    {
        $p1 = $this->work('手動人気1');
        $p2 = $this->work('手動人気2');
        $pk = $this->work('ピックアップ作品');
        $hidden = $this->work('非表示の作品');
        $auto = $this->work('自動集計の作品');

        ContentViewDailyStat::create([
            'viewable_type' => Work::class, 'viewable_id' => $auto->id,
            'viewed_on' => today()->toDateString(), 'view_count' => 999,
        ]);

        HomeFeaturedWork::create(['section' => 'popular', 'work_id' => $p2->id, 'sort_order' => 2]);
        HomeFeaturedWork::create(['section' => 'popular', 'work_id' => $p1->id, 'sort_order' => 1]);
        HomeFeaturedWork::create(['section' => 'popular', 'work_id' => $hidden->id, 'sort_order' => 3, 'is_visible' => false]);
        HomeFeaturedWork::create(['section' => 'pickup', 'work_id' => $pk->id, 'sort_order' => 1]);

        $html = $this->get(route('public.home'))->assertOk()->getContent();

        $popular = $this->sectionHtml($html, 'popular-works');
        $this->assertStringContainsString('手動人気1', $popular);
        $this->assertStringNotContainsString('自動集計の作品', $popular, '手動登録があれば自動集計は出さない');
        $this->assertStringNotContainsString('非表示の作品', $popular);
        $this->assertLessThan(strpos($popular, '手動人気2'), strpos($popular, '手動人気1'));

        $pickup = $this->sectionHtml($html, 'pickup-works');
        $this->assertStringContainsString('ピックアップ作品', $pickup);

        // 並び：タグから探す → 人気作品 → ピックアップ → 作品から探す
        $this->assertTrue(
            strpos($html, 'タグから探す') < strpos($html, 'popular-works-heading')
            && strpos($html, 'popular-works-heading') < strpos($html, 'pickup-works-heading')
            && strpos($html, 'pickup-works-heading') < strpos($html, '作品から探す')
        );
    }

    public function test_popular_falls_back_to_access_ranking_and_pickup_hides_when_empty(): void
    {
        $auto = $this->work('自動集計の作品');
        ContentViewDailyStat::create([
            'viewable_type' => Work::class, 'viewable_id' => $auto->id,
            'viewed_on' => today()->toDateString(), 'view_count' => 5,
        ]);

        $html = $this->get(route('public.home'))->assertOk()->getContent();

        $this->assertStringContainsString('自動集計の作品', $this->sectionHtml($html, 'popular-works'));
        $this->assertStringNotContainsString('pickup-works-heading', $html);
    }

    public function test_unpublished_work_is_not_shown_even_if_registered(): void
    {
        $work = $this->work('あとで非公開');
        HomeFeaturedWork::create(['section' => 'pickup', 'work_id' => $work->id, 'sort_order' => 1]);
        $work->update(['status' => 'draft']);

        $this->get(route('public.home'))->assertOk()->assertDontSee('pickup-works-heading', false);
    }

    // ---------------- NEWS ----------------

    public function test_news_crud_and_home_shows_latest_three_visible(): void
    {
        $admin = $this->superAdmin();

        foreach (['2026-12-01' => 'お知らせ1', '2026-12-05' => 'お知らせ2', '2026-12-10' => 'お知らせ3', '2026-12-15' => 'お知らせ4'] as $date => $body) {
            $this->actingAs($admin)->post(route('admin.home.news.store'), [
                'display_date' => $date, 'body' => $body, 'is_visible' => 1,
            ])->assertRedirect(route('admin.home.index', ['tab' => 'news']));
        }
        $this->actingAs($admin)->post(route('admin.home.news.store'), [
            'display_date' => '2026-12-16', 'body' => '非表示のお知らせ', 'is_visible' => 0,
        ]);

        $html = $this->get(route('public.home'))->assertOk()->getContent();
        $news = $this->sectionHtml($html, 'home-news');

        $this->assertStringContainsString('2026.12.15', $news);
        $this->assertStringContainsString('お知らせ4', $news);
        $this->assertStringContainsString('お知らせ2', $news);
        $this->assertStringNotContainsString('お知らせ1', $news, '4件目以降は出さない');
        $this->assertStringNotContainsString('非表示のお知らせ', $news);
        $this->assertLessThan(strpos($news, 'お知らせ3'), strpos($news, 'お知らせ4'));

        // NEWS は検索窓の下（執筆ツール案内より上）
        $this->assertLessThan(strpos($html, 'writing-tool-cta-title'), strpos($html, 'home-news-heading'));
        $this->assertLessThan(strpos($html, 'home-news-heading'), strpos($html, 'name="keyword"'));

        // 更新・非表示・削除
        $item = HomeNews::where('body', 'お知らせ4')->first();
        $this->actingAs($admin)->put(route('admin.home.news.update', $item), [
            'display_date' => '2026-12-15', 'body' => '更新後のお知らせ', 'link_url' => '/about', 'is_visible' => 1,
        ]);
        $this->assertSame('更新後のお知らせ', $item->fresh()->body);
        $this->get(route('public.home'))->assertSee('href="/about"', false);

        $this->actingAs($admin)->patch(route('admin.home.news.toggle', $item));
        $this->assertFalse($item->fresh()->is_visible);

        $this->actingAs($admin)->delete(route('admin.home.news.destroy', $item));
        $this->assertDatabaseMissing('home_news', ['id' => $item->id]);
    }

    public function test_news_validation_and_escaping(): void
    {
        $admin = $this->superAdmin();

        foreach (['javascript:alert(1)', 'http://example.com', '//evil.example.com', 'ftp://x'] as $badUrl) {
            $this->actingAs($admin)->post(route('admin.home.news.store'), [
                'display_date' => '2026-12-16', 'body' => 'テスト', 'link_url' => $badUrl, 'is_visible' => 1,
            ])->assertSessionHasErrors('link_url');
        }

        $this->actingAs($admin)->post(route('admin.home.news.store'), [
            'display_date' => '2026-12-16', 'body' => str_repeat('あ', HomeNews::BODY_MAX + 1), 'is_visible' => 1,
        ])->assertSessionHasErrors('body');

        $this->actingAs($admin)->post(route('admin.home.news.store'), [
            'display_date' => '2026-12-16', 'body' => '<script>alert(1)</script>', 'link_url' => 'https://example.com/a', 'is_visible' => 1,
        ])->assertSessionHasNoErrors();

        $html = $this->get(route('public.home'))->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $this->sectionHtml($html, 'home-news'));
    }

    /** 指定セクション（aria-labelledby="{id}-heading"）の HTML を切り出す */
    private function sectionHtml(string $html, string $sectionId): string
    {
        $start = strpos($html, 'aria-labelledby="'.$sectionId.'-heading"');
        $this->assertNotFalse($start, $sectionId.' セクションがありません');
        $end = strpos($html, '</section>', $start);

        return substr($html, $start, $end - $start);
    }
}
