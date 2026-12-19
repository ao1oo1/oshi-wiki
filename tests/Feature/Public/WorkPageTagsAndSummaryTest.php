<?php

namespace Tests\Feature\Public;

use App\Models\Character;
use App\Models\Tag;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkPageTagsAndSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function tag(string $name, string $type = 'character', int $sort = 0): Tag
    {
        return Tag::create(['name' => $name, 'slug' => 'slug-'.md5($name.uniqid()), 'type' => $type, 'sort_order' => $sort, 'status' => 'published']);
    }

    public function test_character_cards_show_at_most_five_tags_and_detail_shows_all(): void
    {
        $work = Work::factory()->create(['status' => 'published']);
        $chara = Character::factory()->create(['work_id' => $work->id, 'name' => 'タグ多めキャラ', 'status' => 'published']);
        $names = ['タグ01', 'タグ02', 'タグ03', 'タグ04', 'タグ05', 'タグ06', 'タグ07', 'タグ08'];
        foreach ($names as $i => $name) {
            $chara->tags()->attach($this->tag($name, 'character', $i)->id);
        }

        $html = $this->get(route('public.works.show', $work))->assertOk()->getContent();
        $start = strpos($html, 'タグ多めキャラ');
        $card = substr($html, $start, strpos($html, 'キャラクター詳細', $start) - $start);

        foreach (array_slice($names, 0, 5) as $shown) {
            $this->assertStringContainsString($shown, $card);
        }
        foreach (array_slice($names, 5) as $hidden) {
            $this->assertStringNotContainsString($hidden, $card);
        }
        $this->assertStringContainsString('他3件', $card);
        $this->assertStringContainsString('#character-tags', $card);

        $detail = $this->get(route('public.characters.show', $chara))->assertOk();
        foreach ($names as $name) {
            $detail->assertSee($name);
        }
        $detail->assertSee('id="character-tags"', false);
    }

    public function test_five_or_fewer_tags_have_no_more_link(): void
    {
        $work = Work::factory()->create(['status' => 'published']);
        $chara = Character::factory()->create(['work_id' => $work->id, 'status' => 'published']);
        foreach (['A1', 'A2', 'A3', 'A4', 'A5'] as $name) {
            $chara->tags()->attach($this->tag($name)->id);
        }

        $this->get(route('public.works.show', $work))->assertOk()->assertSee('A5')->assertDontSee('他0件')->assertDontSee('#character-tags', false);
    }

    public function test_title_area_shows_description_and_dedupes_same_name_tags(): void
    {
        $work = Work::factory()->create([
            'title' => '概要テスト作品',
            'description' => "1行目の概要です。\n2行目の概要です。",
            'status' => 'published',
        ]);
        $work->tags()->attach([$this->tag('恋愛', 'genre')->id, $this->tag('恋愛', 'genre')->id, $this->tag('学園', 'genre')->id]);

        $html = $this->get(route('public.works.show', $work))->assertOk()->getContent();

        $this->assertStringContainsString('作品概要', $html);
        $this->assertStringContainsString("1行目の概要です。\n2行目の概要です。", $html);
        $titlePos = strpos($html, '概要テスト作品</h1>') ?: strpos($html, '概要テスト作品');
        $this->assertGreaterThan($titlePos, strpos($html, '1行目の概要です。'));

        $this->assertSame(1, preg_match_all('/<span[^>]*oshi-chip[^>]*>\s*恋愛\s*<\/span>/u', $html), '同じ名前のタグは1つだけ表示');
        $this->assertSame(1, preg_match_all('/<span[^>]*oshi-chip[^>]*>\s*学園\s*<\/span>/u', $html));
    }

    public function test_no_summary_block_without_description(): void
    {
        $work = Work::factory()->create(['description' => null, 'status' => 'published']);

        $this->get(route('public.works.show', $work))->assertOk()->assertDontSee('<p class="public-work-summary__body">', false);
    }
}
