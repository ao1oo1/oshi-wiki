<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\Tag;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 作品一覧・トップの「タグから探す」は、登録件数（公開中の作品＋キャラクター）が
 * 多い順に並び、0件のタグは表示しない。
 */
class PublicWorksTagListOrderTest extends TestCase
{
    use RefreshDatabase;

    private function makeTags(): array
    {
        $works = Work::factory()->count(3)->create(['status' => 'published']);
        $draftWork = Work::factory()->create(['status' => 'draft']);
        $character = Character::factory()->create([
            'work_id' => $works[0]->id,
            'status' => 'published',
        ]);

        $few = Tag::factory()->create(['name' => 'いちけんタグ', 'slug' => 'few']);
        $many = Tag::factory()->create(['name' => 'よんけんタグ', 'slug' => 'many']);
        $middle = Tag::factory()->create(['name' => 'にけんタグ', 'slug' => 'middle']);
        $zero = Tag::factory()->create(['name' => 'ぜろけんタグ', 'slug' => 'zero']);
        $draftOnly = Tag::factory()->create(['name' => 'したがきだけタグ', 'slug' => 'draft-only']);

        $few->works()->attach($works[0]->id);
        $many->works()->attach($works->pluck('id')->all());
        $many->characters()->attach($character->id);
        $middle->characters()->attach($character->id);
        $middle->works()->attach($works[1]->id);
        $draftOnly->works()->attach($draftWork->id);

        return compact('few', 'many', 'middle', 'zero', 'draftOnly');
    }

    public function test_works_index_lists_tags_by_count_and_hides_empty_tags(): void
    {
        $this->makeTags();

        $this->get('/works')
            ->assertOk()
            ->assertSeeInOrder(['よんけんタグ', 'にけんタグ', 'いちけんタグ'])
            ->assertDontSee('ぜろけんタグ')
            ->assertDontSee('したがきだけタグ');
    }

    public function test_home_lists_tags_by_count_and_hides_empty_tags(): void
    {
        $this->makeTags();

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['よんけんタグ', 'にけんタグ', 'いちけんタグ'])
            ->assertDontSee('ぜろけんタグ')
            ->assertDontSee('したがきだけタグ');
    }
}
