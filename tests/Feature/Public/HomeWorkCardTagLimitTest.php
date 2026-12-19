<?php

namespace Tests\Feature\Public;

use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeWorkCardTagLimitTest extends TestCase
{
    use RefreshDatabase;

    private function workWithTags(array $names): Work
    {
        $work = Work::factory()->create(['title' => 'タグ上限作品', 'status' => 'published', 'parent_work_id' => null]);
        foreach ($names as $i => $name) {
            $id = DB::table('tags')->insertGetId([
                'name' => $name, 'slug' => 'limit-tag-'.$i, 'type' => 'genre', 'status' => 'published',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $work->tags()->attach($id);
        }

        return $work;
    }

    public function test_home_card_shows_at_most_five_unique_tags_with_more_count(): void
    {
        // 同名タグ（タグ1）が重複していても1つとして数える：ユニーク7件 → 5件表示＋他2件
        $this->workWithTags(['タグ1', 'タグ2', 'タグ1', 'タグ3', 'タグ4', 'タグ5', 'タグ6', 'タグ7']);

        $page = $this->get(route('public.home'))->assertOk()->getContent();
        // 「作品から探す」のカード部分だけを対象にする（上の「タグから探す」欄は除く）
        $html = substr($page, (int) strpos($page, 'oshi-card-grid'));
        $this->assertSame(1, substr_count($html, 'タグ1'));
        foreach (['タグ2', 'タグ3', 'タグ4', 'タグ5'] as $name) {
            $this->assertStringContainsString($name, $html);
        }
        $this->assertStringNotContainsString('タグ6', $html);
        $this->assertStringNotContainsString('タグ7', $html);
        $this->assertStringContainsString('他2件', $html);
    }

    public function test_home_card_without_extra_tags_has_no_more_count(): void
    {
        $this->workWithTags(['タグA', 'タグB']);

        $this->get(route('public.home'))->assertOk()->assertSee('タグA')->assertSee('タグB')->assertDontSee('他0件');
    }

    public function test_works_index_still_shows_all_tags(): void
    {
        $this->workWithTags(['タグ1', 'タグ2', 'タグ3', 'タグ4', 'タグ5', 'タグ6', 'タグ7']);

        $this->get(route('public.works.index'))->assertOk()->assertSee('タグ6')->assertSee('タグ7')->assertDontSee('他2件');
    }
}
