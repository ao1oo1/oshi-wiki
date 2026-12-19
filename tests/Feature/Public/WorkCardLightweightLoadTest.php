<?php

namespace Tests\Feature\Public;

use App\Models\Character;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * トップページ・作品一覧の作品カードは表示分だけを軽く読み込む（メモリ上限超過による500の再発防止）。
 */
class WorkCardLightweightLoadTest extends TestCase
{
    use RefreshDatabase;

    private function link(Work $work, array $attributes): Character
    {
        $character = Character::factory()->create(array_merge([
            'work_id' => $work->id,
            'status' => 'published',
        ], $attributes));

        DB::table('character_work')->updateOrInsert(
            ['character_id' => $character->id, 'work_id' => $work->id],
            ['sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        return $character;
    }

    public function test_card_shows_up_to_four_published_characters_only(): void
    {
        $work = Work::factory()->create(['title' => 'カード作品', 'status' => 'published']);

        foreach (['公開キャラ1', '公開キャラ2', '公開キャラ3', '公開キャラ4', '公開キャラ5'] as $name) {
            $this->link($work, ['name' => $name]);
        }
        $this->link($work, ['name' => '下書きキャラ', 'status' => 'draft']);
        $this->link($work, ['name' => '削除済みキャラ'])->delete();

        foreach ([route('public.home'), route('public.works.index')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSeeInOrder(['公開キャラ1', '公開キャラ2', '公開キャラ3', '公開キャラ4'])
                ->assertDontSee('公開キャラ5')
                ->assertDontSee('下書きキャラ')
                ->assertDontSee('削除済みキャラ');
        }
    }

    public function test_home_lists_at_most_nine_latest_works_and_works_index_lists_all(): void
    {
        foreach (range(1, 12) as $i) {
            Work::factory()->create([
                'title' => sprintf('一覧作品%02d', $i),
                'status' => 'published',
                'parent_work_id' => null,
                'created_at' => now()->subMinutes(100 - $i),
            ]);
        }

        $home = $this->get(route('public.home'))->assertOk();
        $home->assertSee('一覧作品12')->assertSee('一覧作品04')->assertDontSee('一覧作品03');
        $home->assertSee('作品をすべて見る');

        $this->get(route('public.works.index'))
            ->assertOk()
            ->assertSee('一覧作品01')
            ->assertSee('一覧作品12');
    }

    public function test_card_shows_work_tags(): void
    {
        $work = Work::factory()->create(['title' => 'タグ付き作品', 'status' => 'published']);
        $tagId = DB::table('tags')->insertGetId([
            'name' => 'カード用タグ',
            'slug' => 'card-tag',
            'type' => 'genre',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $work->tags()->attach($tagId);

        $this->get(route('public.home'))->assertOk()->assertSee('カード用タグ');
    }
}
