<?php

namespace Tests\Feature\Character;

use App\Models\Character;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CharacterVoiceActorsTest extends TestCase
{
    use RefreshDatabase;

    private const CV = "アニメ1期は声優ア子。\n2期より声優イ子。\nゲーム版は声優ウ子。";

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->refresh();
    }

    public function test_admin_can_save_multiline_voice_actors(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['status' => 'published']);

        $this->actingAs($admin)->post(route('admin.characters.store'), [
            'work_id' => $work->id, 'name' => 'CVテスト', 'status' => 'published', 'voice_actors' => self::CV,
        ])->assertSessionHasNoErrors();

        $character = Character::where('name', 'CVテスト')->sole();
        $this->assertSame(self::CV, $character->voice_actors);

        $this->actingAs($admin)->get(route('admin.characters.edit', $character))
            ->assertOk()->assertSee('CV（声優）')->assertSee('2期より声優イ子。');
        $this->actingAs($admin)->get(route('admin.characters.show', $character))
            ->assertOk()->assertSee('ゲーム版は声優ウ子。');

        $this->actingAs($admin)->post(route('admin.characters.store'), [
            'work_id' => $work->id, 'name' => '長すぎ', 'status' => 'draft', 'voice_actors' => str_repeat('あ', 2001),
        ])->assertSessionHasErrors('voice_actors');
    }

    public function test_public_page_shows_voice_actors_only_when_filled(): void
    {
        $work = Work::factory()->create(['status' => 'published']);
        $with = Character::factory()->create(['work_id' => $work->id, 'status' => 'published', 'voice_actors' => self::CV]);
        $without = Character::factory()->create(['work_id' => $work->id, 'status' => 'published', 'voice_actors' => null]);

        $this->get(route('public.characters.show', $with))->assertOk()
            ->assertSee('CV（声優）')->assertSee("2期より声優イ子。\nゲーム版は声優ウ子。", false);
        $this->get(route('public.characters.show', $without))->assertOk()->assertDontSee('CV（声優）');
    }

    public function test_keyword_search_finds_by_voice_actor(): void
    {
        $work = Work::factory()->create(['title' => '声優検索テスト作品', 'status' => 'published']);
        $character = Character::factory()->create(['work_id' => $work->id, 'name' => '検索される子', 'status' => 'published', 'voice_actors' => self::CV]);

        $this->get(route('public.works.index', ['keyword' => '声優イ子']))->assertOk()->assertSee('声優検索テスト作品');
        $this->actingAs($this->admin())->get(route('admin.characters.index', ['keyword' => '声優イ子']))
            ->assertOk()->assertSee('検索される子');
    }

    public function test_csv_import_export_and_cv_alias(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['status' => 'published']);

        // 列名 cv でも取り込める・セル内の改行も残る
        $csv = "work_id,name,cv\n{$work->id},CSV子,\"".str_replace('"', '""', self::CV)."\"\n";
        $this->actingAs($admin)->post(route('admin.characters.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('c.csv', $csv), 'default_status' => 'published',
        ])->assertSessionHas('csv_errors', []);
        $character = Character::where('name', 'CSV子')->sole();
        $this->assertSame(self::CV, $character->voice_actors);

        // 「CVだけ更新」
        $csv2 = "character_id,name,voice_actors\n{$character->id},変えない名前,声優エ子\n";
        $this->actingAs($admin)->post(route('admin.characters.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('c.csv', $csv2),
            'update_mode' => 'selected', 'update_fields' => ['voice_actors'],
        ]);
        $character->refresh();
        $this->assertSame(['CSV子', '声優エ子'], [$character->name, $character->voice_actors]);

        $export = $this->actingAs($admin)->get(route('admin.characters.csv-export'))->assertOk();
        $export = $export->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $export->streamedContent() : $export->getContent();
        $this->assertStringContainsString('voice_actors', $export);
        $this->assertStringContainsString('声優エ子', $export);
    }

    public function test_sample_csv_columns_are_aligned_and_importable(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['status' => 'published']);
        $content = $this->actingAs($admin)->get(route('admin.characters.csv-import.sample'))->assertOk()->getContent();

        $handle = fopen('php://temp', 'r+'); fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $content)); rewind($handle);
        $header = fgetcsv($handle, null, ',', '"', ''); $row = fgetcsv($handle, null, ',', '"', '');
        $this->assertCount(count($header), $row, 'ヘッダーと値の数がそろっている');
        $sample = array_combine($header, $row);
        $this->assertSame('苗字　名前', $sample['name']);
        $this->assertSame('16歳', $sample['age']);
        $this->assertStringContainsString('2期以降', $sample['voice_actors']);
        $this->assertSame('draft', $sample['status']);

        // そのまま（登録先の作品を選んで）取り込める
        $this->actingAs($admin)->post(route('admin.characters.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('sample.csv', $content), 'work_id' => $work->id,
        ])->assertSessionHas('csv_errors', []);
        $this->assertSame('16歳', Character::where('name', '苗字　名前')->sole()->age);
    }

    public function test_text_import_reads_cv_label(): void
    {
        $work = Work::factory()->create(['status' => 'published']);
        $this->actingAs($this->admin())->post(route('admin.characters.import.store'), [
            'work_id' => $work->id, 'status' => 'draft',
            'raw_text' => "名前: テキスト子\nCV: アニメ1期は声優ア子。\n2期より声優イ子。\n性別: 女性",
        ]);
        $this->assertSame("アニメ1期は声優ア子。\n2期より声優イ子。", Character::where('name', 'テキスト子')->sole()->voice_actors);
    }
}
