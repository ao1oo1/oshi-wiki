<?php

namespace Tests\Feature\Admin;

use App\Models\Character;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use App\Support\TagTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TagTaxonomyTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->refresh();
    }

    // ---------------- 管理画面：登録・編集 ----------------

    public function test_create_tag_with_fixed_type_subcategory_and_details(): void
    {
        $this->actingAs($this->superAdmin())->post(route('admin.tags.store'), [
            'name' => '幼なじみ',
            'reading' => 'おさななじみ',
            'aliases' => "幼馴染、おさななじみ\n幼馴染",
            'type' => '関係性',            // 日本語の表示名でも受け付ける
            'subcategory' => 'friendship',
            'applies_to' => '',             // 空なら種類に合わせて自動
            'summary' => '子どもの頃から近くで育った間柄',
            'description' => '詳しい説明',
            'writing_notes' => '呼び方の変化に注目',
            'sort_order' => '5',
            'status' => 'published',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.tags.index'));

        $tag = Tag::where('name', '幼なじみ')->sole();
        $this->assertSame('relationship', $tag->type);
        $this->assertSame('friendship', $tag->subcategory);
        $this->assertSame('characters', $tag->applies_to);
        $this->assertSame("幼馴染\nおさななじみ", $tag->aliases);
        $this->assertSame(['幼馴染', 'おさななじみ'], $tag->aliasList());
        $this->assertSame('呼び方の変化に注目', $tag->writing_notes);
        $this->assertSame(5, $tag->sort_order);
        $this->assertSame('関係性 › 友情・仲間', $tag->classification_label);
    }

    public function test_invalid_type_or_mismatched_subcategory_is_rejected(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('admin.tags.store'), ['name' => 'A', 'type' => 'unknown'])
            ->assertSessionHasErrors('type');
        $this->actingAs($admin)->post(route('admin.tags.store'), ['name' => 'B', 'type' => 'genre', 'subcategory' => 'speech'])
            ->assertSessionHasErrors('subcategory');
        $this->actingAs($admin)->post(route('admin.tags.store'), ['name' => 'C', 'type' => 'genre', 'reading' => '漢字のよみ'])
            ->assertSessionHasErrors('reading');

        $this->assertSame(0, Tag::count());
    }

    public function test_edit_screen_shows_selects_and_legacy_value(): void
    {
        $tag = Tag::create(['name' => '旧タグ', 'slug' => 'old', 'type' => 'other', 'legacy_type' => '謎の分類', 'status' => 'published']);

        $this->actingAs($this->superAdmin())->get(route('admin.tags.edit', $tag))
            ->assertOk()
            ->assertSee('data-tag-type', false)
            ->assertSee('キャラクターの特徴')
            ->assertSee('整理前の種類：謎の分類')
            ->assertSee('二次創作で使うときのポイント');
    }

    public function test_index_filter_uses_fixed_types(): void
    {
        Tag::create(['name' => '学園', 'slug' => 'gakuen', 'type' => 'genre', 'status' => 'published']);
        Tag::create(['name' => '敬語', 'slug' => 'keigo', 'type' => 'character', 'subcategory' => 'speech', 'status' => 'published']);

        $this->actingAs($this->superAdmin())->get(route('admin.tags.index', ['type' => 'character']))
            ->assertOk()
            ->assertSee('<option value="relationship"', false)
            ->assertSee('キャラクターの特徴 › 口調・話し方')
            ->assertDontSee('>学園<', false);
    }

    // ---------------- 取り込み ----------------

    public function test_csv_import_accepts_new_columns_and_rejects_unknown_type(): void
    {
        $existing = Tag::create([
            'name' => '既存', 'slug' => 'kizon', 'type' => 'genre', 'subcategory' => 'setting',
            'summary' => '残る説明', 'applies_to' => 'works', 'status' => 'published',
        ]);

        $csv = "\xEF\xBB\xBF".implode("\n", [
            'tag_id,name,reading,aliases,type,subcategory,applies_to,summary,status',
            ',敬語キャラ,けいごきゃら,丁寧語、ですます口調,キャラクターの特徴,口調・話し方,characters,基本は敬語,published',
            ',変なタグ,,,存在しない種類,,,,published',
            ",忍者,にんじゃ,,genre,theme,,,published",
        ])."\n";
        $csvUpdate = "tag_id,name,type\n{$existing->id},既存（改名）,genre\n";

        $admin = $this->superAdmin();
        $this->actingAs($admin)->post(route('admin.tags.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('tags.csv', $csv), 'status' => 'published',
        ])->assertRedirect();

        $keigo = Tag::where('name', '敬語キャラ')->sole();
        $this->assertSame(['character', 'speech', 'characters'], [$keigo->type, $keigo->subcategory, $keigo->applies_to]);
        $this->assertSame("丁寧語\nですます口調", $keigo->aliases);
        $this->assertSame('both', Tag::where('name', '忍者')->sole()->applies_to);
        $this->assertNull(Tag::where('name', '変なタグ')->first(), '使えない種類の行は取り込まない');
        $this->assertStringContainsString('存在しない種類', implode(' ', session('csv_errors')));

        // 既存タグの更新：列が無い項目は今の値のまま
        $this->actingAs($admin)->post(route('admin.tags.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('tags.csv', $csvUpdate), 'status' => 'published',
        ]);
        $existing->refresh();
        $this->assertSame('既存（改名）', $existing->name);
        $this->assertSame(['setting', '残る説明', 'works', 'published'], [$existing->subcategory, $existing->summary, $existing->applies_to, $existing->status]);
    }

    public function test_text_import_works_with_new_labels(): void
    {
        $text = "■幼なじみ\nタグ名: 幼なじみ\nよみがな: おさななじみ\n別名: 幼馴染\n種類: 関係性\n小分類: 友情・仲間\n短い説明: 子どもの頃からの間柄\n説明:\n長い説明\nポイント: 呼び方に注目";

        $this->actingAs($this->superAdmin())->post(route('admin.tags.import.store'), [
            'raw_text' => $text, 'status' => 'published',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $tag = Tag::where('name', '幼なじみ')->sole();
        $this->assertSame(['relationship', 'friendship', 'おさななじみ', '呼び方に注目'], [$tag->type, $tag->subcategory, $tag->reading, $tag->writing_notes]);
    }

    public function test_csv_sample_contains_new_columns(): void
    {
        $content = $this->actingAs($this->superAdmin())->get(route('admin.tags.csv-import.sample'))->assertOk()->getContent();
        $this->assertStringContainsString('name,reading,aliases,type,subcategory,applies_to,summary,description,writing_notes,sort_order,status', $content);
    }

    // ---------------- 作品・キャラクターへの付与と補足 ----------------

    public function test_character_form_offers_character_tags_and_saves_notes(): void
    {
        $admin = $this->superAdmin();
        $work = Work::factory()->create(['status' => 'published']);
        $character = Character::factory()->create(['work_id' => $work->id, 'name' => 'テストキャラ', 'status' => 'published']);
        $charTag = Tag::create(['name' => '幼なじみ', 'slug' => 'osana', 'type' => 'relationship', 'applies_to' => 'characters', 'status' => 'published']);
        $workOnly = Tag::create(['name' => '作品専用タグ', 'slug' => 'work-only', 'type' => 'genre', 'applies_to' => 'works', 'status' => 'published']);
        $attachedWorkOnly = Tag::create(['name' => '以前から付いている作品タグ', 'slug' => 'legacy', 'type' => 'genre', 'applies_to' => 'works', 'status' => 'published']);
        $character->tags()->attach($attachedWorkOnly->id);

        $this->actingAs($admin)->get(route('admin.characters.edit', $character))
            ->assertOk()
            ->assertSee('幼なじみ')
            ->assertDontSee('作品専用タグ')
            ->assertSee('以前から付いている作品タグ'); // 付いているタグは消えないよう表示する

        $this->actingAs($admin)->put(route('admin.characters.update', $character), [
            'work_id' => $work->id,
            'name' => 'テストキャラ',
            'status' => 'published',
            'tag_ids' => [$charTag->id, $attachedWorkOnly->id],
            'tag_notes' => [$charTag->id => '〇〇とは幼稚園から一緒', $workOnly->id => '未選択なので無視される'],
        ])->assertSessionHasNoErrors();

        $character->refresh()->load('tags');
        $this->assertSame('〇〇とは幼稚園から一緒', $character->tags->firstWhere('id', $charTag->id)->pivot->note);
        $this->assertNull($character->tags->firstWhere('id', $attachedWorkOnly->id)->pivot->note);
        $this->assertFalse($character->tags->contains('id', $workOnly->id));

        // 補足を渡さない同期（CSV取り込みなど）では、補足は消えない
        app(\App\Repositories\CharacterRepository::class)->syncTags($character, [$charTag->id, $attachedWorkOnly->id]);
        $this->assertSame('〇〇とは幼稚園から一緒', $character->fresh()->tags->firstWhere('id', $charTag->id)->pivot->note);

        $this->actingAs($admin)->get(route('admin.characters.edit', $character))
            ->assertSee('value="〇〇とは幼稚園から一緒"', false);
    }

    public function test_work_form_offers_work_tags_and_saves_notes(): void
    {
        $admin = $this->superAdmin();
        $work = Work::factory()->create(['title' => 'タグテスト作品', 'status' => 'published']);
        $genre = Tag::create(['name' => '学園', 'slug' => 'gakuen', 'type' => 'genre', 'applies_to' => 'both', 'status' => 'published']);
        Tag::create(['name' => 'キャラ専用タグ', 'slug' => 'chara-only', 'type' => 'character', 'applies_to' => 'characters', 'status' => 'published']);

        $this->actingAs($admin)->get(route('admin.works.edit', $work))
            ->assertOk()->assertSee('学園')->assertDontSee('キャラ専用タグ');

        $work->tags()->sync([$genre->id => ['note' => '学園編以降']]);
        $this->assertSame('学園編以降', $work->fresh()->tags->first()->pivot->note);
    }

    // ---------------- 公開ページ ----------------

    public function test_public_tag_list_is_grouped_and_hides_meta(): void
    {
        Tag::create(['name' => '学園', 'slug' => 'gakuen', 'type' => 'genre', 'status' => 'published', 'summary' => '学校が舞台']);
        Tag::create(['name' => '幼なじみ', 'slug' => 'osana', 'type' => 'relationship', 'status' => 'published']);
        Tag::create(['name' => '一人称あり', 'slug' => 'meta1', 'type' => 'meta', 'status' => 'published']);

        $html = $this->get(route('public.tags.index'))->assertOk()->getContent();

        $this->assertStringContainsString('ジャンル・作品の特徴', $html);
        $this->assertStringContainsString('title="学校が舞台"', $html);
        $this->assertLessThan(strpos($html, '幼なじみ'), strpos($html, '学園'));
        $this->assertStringNotContainsString('一人称あり', $html);
    }

    public function test_public_search_matches_tag_aliases(): void
    {
        $work = Work::factory()->create(['title' => '別名検索テスト作品', 'status' => 'published']);
        $tag = Tag::create(['name' => '幼なじみ', 'slug' => 'osana', 'type' => 'relationship', 'aliases' => "幼馴染", 'status' => 'published']);
        $work->tags()->attach($tag->id);

        $this->get(route('public.works.index', ['keyword' => '幼馴染']))
            ->assertOk()->assertSee('別名検索テスト作品');
    }

    // ---------------- 分類の定義 ----------------

    public function test_taxonomy_resolution(): void
    {
        $this->assertSame('genre', TagTaxonomy::resolveTypeOrOther('ＧＥＮＲＥ'));
        $this->assertSame('character', TagTaxonomy::resolveTypeOrOther('所属'));
        $this->assertSame('genre', TagTaxonomy::resolveTypeOrOther('work'));
        $this->assertSame('other', TagTaxonomy::resolveTypeOrOther('general'));
        $this->assertSame('other', TagTaxonomy::resolveTypeOrOther('謎'));
        $this->assertSame('speech', TagTaxonomy::resolveSubcategory('character', '口調・話し方'));
        $this->assertNull(TagTaxonomy::resolveSubcategory('genre', 'speech'));
        $this->assertSame('data_status', TagTaxonomy::resolveSubcategory('meta', 'data_status'));
    }
}
