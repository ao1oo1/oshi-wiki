<?php

namespace Tests\Feature\Admin;

use App\Models\HomeNews;
use App\Models\Role;
use App\Models\User;
use App\Models\XTagTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XTagTemplateTest extends TestCase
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
        $role = Role::query()->firstOrCreate(['name' => User::ROLE_STAFF], ['label' => 'スタッフ', 'description' => '']);

        return User::factory()->create(['role_id' => $role->id, 'is_super_admin' => false, 'status' => 'active']);
    }

    public function test_only_super_admin_can_manage_tags(): void
    {
        $tag = XTagTemplate::create(['position' => 'tail', 'text' => '#夢女子']);
        $staff = $this->staff();

        $this->actingAs($staff)->post(route('admin.home.x.tags.store'), ['position' => 'tail', 'text' => '#a'])->assertForbidden();
        $this->actingAs($staff)->put(route('admin.home.x.tags.update', $tag), ['position' => 'tail', 'text' => '#a'])->assertForbidden();
        $this->actingAs($staff)->patch(route('admin.home.x.tags.move', $tag), ['direction' => 'up'])->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.home.x.tags.destroy', $tag))->assertForbidden();
    }

    public function test_tags_are_normalized_and_duplicates_rejected(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('admin.home.x.tags.store'), [
            'position' => 'tail', 'text' => '夢女子　＃二次創作  #夢女子さんと繋がりたい #夢女子', 'is_default' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.home.x.tags.store'), [
            'position' => 'head', 'text' => ' 【作品 情報】 ',
        ])->assertSessionHasNoErrors();

        $tail = XTagTemplate::where('position', 'tail')->sole();
        $this->assertSame('#夢女子 #二次創作 #夢女子さんと繋がりたい', $tail->text);
        $this->assertTrue($tail->is_default);
        $this->assertSame('【作品情報】', XTagTemplate::where('position', 'head')->sole()->text);

        // 「#」の有無・全角スペースが違うだけの重複は登録できない
        $this->actingAs($admin)->post(route('admin.home.x.tags.store'), [
            'position' => 'tail', 'text' => '#夢女子　#二次創作 #夢女子さんと繋がりたい',
        ])->assertSessionHasErrors('text');
        $this->actingAs($admin)->post(route('admin.home.x.tags.store'), ['position' => 'tail', 'text' => '# ＃'])
            ->assertSessionHasErrors('text');
        $this->actingAs($admin)->post(route('admin.home.x.tags.store'), ['position' => 'middle', 'text' => 'x'])
            ->assertSessionHasErrors('position');

        $this->assertSame(2, XTagTemplate::count());
    }

    public function test_update_move_and_delete(): void
    {
        $admin = $this->superAdmin();
        $a = XTagTemplate::create(['position' => 'tail', 'text' => '#A', 'sort_order' => 1]);
        $b = XTagTemplate::create(['position' => 'tail', 'text' => '#B', 'sort_order' => 2]);

        $this->actingAs($admin)->put(route('admin.home.x.tags.update', $a), ['position' => 'tail', 'text' => 'A2', 'is_default' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('#A2', $a->fresh()->text);
        $this->assertTrue($a->fresh()->is_default);

        // 自分自身と同じ値での更新は重複扱いしない
        $this->actingAs($admin)->put(route('admin.home.x.tags.update', $a), ['position' => 'tail', 'text' => '#A2'])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->patch(route('admin.home.x.tags.move', $b), ['direction' => 'up']);
        $this->assertSame(['#B', '#A2'], XTagTemplate::ordered()->pluck('text')->all());

        $this->actingAs($admin)->delete(route('admin.home.x.tags.destroy', $b));
        $this->assertSame(['#A2'], XTagTemplate::ordered()->pluck('text')->all());
    }

    public function test_compose_screen_lists_tags_as_checkboxes(): void
    {
        $admin = $this->superAdmin();
        XTagTemplate::create(['position' => 'tail', 'text' => '#夢女子 #二次創作', 'is_default' => true, 'sort_order' => 1]);
        XTagTemplate::create(['position' => 'head', 'text' => '【作品情報】', 'sort_order' => 1]);
        $news = HomeNews::create(['display_date' => '2026-12-17', 'body' => 'ホタルの嫁入りを追加しました。', 'link_url' => '/works/132', 'is_visible' => true]);

        $html = $this->actingAs($admin)
            ->get(route('admin.home.index', ['tab' => 'news', 'x' => $news->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-text="【作品情報】"', $html);
        $this->assertStringContainsString('data-position="tail"', $html);
        $this->assertStringContainsString('data-default="1"', $html);
        // 見出しタグが先に並ぶ
        $this->assertLessThan(strpos($html, 'data-text="#夢女子 #二次創作"'), strpos($html, 'data-text="【作品情報】"'));
        // 管理欄
        $this->assertStringContainsString('X投稿の定型タグ', $html);
        $this->assertStringContainsString('最初からチェック', $html);
    }
}
