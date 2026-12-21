<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\Tag;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 作品一覧・トップの「タグから探す」は、「ジャンル・作品の特徴」タグだけを
 * 公開中の作品の登録件数が多い順に並べ、0件のタグは表示しない。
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

        $genre = ['type' => 'genre'];
        $few = Tag::factory()->create(['name' => 'いちけんタグ', 'slug' => 'few'] + $genre);
        $many = Tag::factory()->create(['name' => 'さんけんタグ', 'slug' => 'many'] + $genre);
        $middle = Tag::factory()->create(['name' => 'にけんタグ', 'slug' => 'middle'] + $genre);
        $zero = Tag::factory()->create(['name' => 'ぜろけんタグ', 'slug' => 'zero'] + $genre);
        $draftOnly = Tag::factory()->create(['name' => 'したがきだけタグ', 'slug' => 'draft-only'] + $genre);
        $charaOnly = Tag::factory()->create(['name' => 'キャラだけジャンル', 'slug' => 'chara-only'] + $genre);
        $characterTag = Tag::factory()->create(['name' => 'キャラ特徴タグ', 'slug' => 'chara-tag', 'type' => 'character']);

        $few->works()->attach($works[0]->id);
        $many->works()->attach($works->pluck('id')->all());
        $middle->works()->attach([$works[1]->id, $works[2]->id]);
        $draftOnly->works()->attach($draftWork->id);
        // キャラクターにだけ付いているジャンルタグは作品0件として扱う
        $charaOnly->characters()->attach($character->id);
        // キャラクターの特徴タグは作品に付いていても出さない
        $characterTag->works()->attach($works->pluck('id')->all());

        return compact('few', 'many', 'middle', 'zero', 'draftOnly', 'charaOnly', 'characterTag');
    }

    public function test_works_index_lists_tags_by_count_and_hides_empty_tags(): void
    {
        $this->makeTags();

        $this->assertTagSection($this->get('/works')->assertOk()->getContent());
    }

    public function test_home_lists_tags_by_count_and_hides_empty_tags(): void
    {
        $this->makeTags();

        $this->assertTagSection($this->get('/')->assertOk()->getContent());
    }

    private function assertTagSection(string $html): void
    {
        // 「タグから探す」の欄だけを取り出して確認する（作品カードのタグは対象外）
        $start = mb_strpos($html, 'タグから探す');
        $this->assertNotFalse($start);
        $section = mb_substr($html, $start, mb_strpos($html, '</section>', $start) - $start);

        $this->assertMatchesRegularExpression('/さんけんタグ.*にけんタグ.*いちけんタグ/su', $section);
        foreach (['ぜろけんタグ', 'したがきだけタグ', 'キャラだけジャンル', 'キャラ特徴タグ'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $section);
        }
    }
}
