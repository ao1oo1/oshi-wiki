<?php

namespace Tests\Feature\Character;

use App\Models\Character;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CharacterCsvUpdateModesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Work $work;
    private Character $chara;
    private Tag $tagA;
    private Tag $tagB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->forceFill(['is_super_admin' => true])->save();

        $this->work = Work::factory()->create(['status' => 'published']);
        $this->chara = Character::factory()->create([
            'work_id' => $this->work->id, 'name' => '元の名前', 'personality' => '元の性格',
            'first_person' => '私', 'status' => 'published',
        ]);
        $this->tagA = Tag::create(['name' => 'タグA', 'slug' => 'tag-a', 'type' => 'other', 'status' => 'published']);
        $this->tagB = Tag::create(['name' => 'タグB', 'slug' => 'tag-b', 'type' => 'other', 'status' => 'published']);
        $this->chara->tags()->attach($this->tagA->id, ['note' => 'Aの補足']);
    }

    private function csv(array $rows): UploadedFile
    {
        $lines = array_map(fn (array $r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)), $rows);

        return UploadedFile::fake()->createWithContent('characters.csv', implode("\n", $lines)."\n");
    }

    private function import(array $rows, array $options = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.characters.csv-import.store'), $options + [
            'csv_file' => $this->csv($rows),
            'default_status' => 'draft',
        ]);
    }

    public function test_tags_only_update_with_minimal_columns(): void
    {
        // character_id とタグ列だけのCSVでも更新できる
        $this->import(
            [['character_id', 'tag_names'], [$this->chara->id, 'タグA,タグB']],
            ['update_mode' => 'selected', 'update_fields' => ['tags'], 'tag_mode' => 'replace']
        )->assertSessionHas('success')->assertSessionHas('csv_errors', []);

        $this->chara->refresh();
        $this->assertSame('元の名前', $this->chara->name);
        $this->assertSame('元の性格', $this->chara->personality);
        $this->assertEqualsCanonicalizing([$this->tagA->id, $this->tagB->id], $this->chara->tags->pluck('id')->all());
        $this->assertSame('Aの補足', $this->chara->tags->firstWhere('id', $this->tagA->id)->pivot->note, '置き換えでも残るタグの補足は消えない');
    }

    public function test_only_selected_fields_are_updated_and_blanks_kept(): void
    {
        $this->import(
            [['character_id', 'work_id', 'name', 'personality', 'first_person', 'tag_names'],
             [$this->chara->id, $this->work->id, '新しい名前', '新しい性格', '', 'タグB']],
            ['update_mode' => 'selected', 'update_fields' => ['personality', 'first_person'], 'blank_value_mode' => 'keep']
        );

        $this->chara->refresh();
        $this->assertSame('元の名前', $this->chara->name, '選んでいない項目は変えない');
        $this->assertSame('新しい性格', $this->chara->personality);
        $this->assertSame('私', $this->chara->first_person, '空欄は今の値のまま');
        $this->assertSame([$this->tagA->id], $this->chara->tags->pluck('id')->all(), 'タグは選んでいないので変えない');
    }

    public function test_blank_clear_mode_clears_selected_fields(): void
    {
        $this->import(
            [['character_id', 'first_person'], [$this->chara->id, '']],
            ['update_mode' => 'selected', 'update_fields' => ['first_person'], 'blank_value_mode' => 'clear']
        );
        $this->assertNull($this->chara->fresh()->first_person);
    }

    public function test_non_blank_mode_updates_all_columns_except_blanks(): void
    {
        $this->import(
            [['character_id', 'work_id', 'name', 'personality', 'first_person'], [$this->chara->id, $this->work->id, '', '新しい性格', '']],
            ['update_mode' => 'non_blank', 'blank_value_mode' => 'clear']
        );
        $this->chara->refresh();
        $this->assertSame(['元の名前', '新しい性格', '私'], [$this->chara->name, $this->chara->personality, $this->chara->first_person]);
    }

    public function test_create_only_and_update_only(): void
    {
        $rows = [['character_id', 'work_id', 'name'], [$this->chara->id, $this->work->id, '変更'], ['', $this->work->id, '新キャラ']];

        $this->import($rows, ['update_mode' => 'create_only'])->assertSessionHas('success', fn ($m) => str_contains($m, '1件は変更しませんでした'));
        $this->assertSame('元の名前', $this->chara->fresh()->name);
        $this->assertTrue(Character::where('name', '新キャラ')->exists());

        $this->import([['character_id', 'work_id', 'name'], [$this->chara->id, $this->work->id, '変更'], ['', $this->work->id, '別の新キャラ']],
            ['update_mode' => 'update_only', 'update_fields' => ['name']]);
        $this->assertSame('変更', $this->chara->fresh()->name);
        $this->assertFalse(Character::where('name', '別の新キャラ')->exists());
    }

    public function test_tag_append_and_detach_modes(): void
    {
        $this->import([['character_id', 'tag_names'], [$this->chara->id, 'タグB']], ['update_mode' => 'selected', 'update_fields' => ['tags'], 'tag_mode' => 'append']);
        $this->assertEqualsCanonicalizing([$this->tagA->id, $this->tagB->id], $this->chara->fresh()->tags->pluck('id')->all());

        $this->import([['character_id', 'tag_names'], [$this->chara->id, 'タグA']], ['update_mode' => 'selected', 'update_fields' => ['tags'], 'tag_mode' => 'detach']);
        $this->assertSame([$this->tagB->id], $this->chara->fresh()->tags->pluck('id')->all());
    }

    public function test_work_links_change_only_when_selected(): void
    {
        $other = Work::factory()->create(['status' => 'published']);
        $rows = [['character_id', 'primary_work_id', 'work_ids'], [$this->chara->id, $other->id, $this->work->id]];

        $this->import($rows, ['update_mode' => 'selected', 'update_fields' => ['personality']]);
        $this->assertSame($this->work->id, (int) $this->chara->fresh()->work_id);

        $this->import($rows, ['update_mode' => 'selected', 'update_fields' => ['works']]);
        $this->assertSame($other->id, (int) $this->chara->fresh()->work_id);
        $this->assertEqualsCanonicalizing([$this->work->id, $other->id], $this->chara->fresh()->linkedWorks->pluck('id')->all());
    }

    public function test_new_rows_still_require_work_and_name(): void
    {
        $this->import([['character_id', 'work_id', 'name'], ['', '', '名前だけ'], ['', $this->work->id, '']], ['update_mode' => 'all'])
            ->assertSessionHas('csv_errors', fn ($errors) => count($errors) === 2
                && str_contains($errors[0], '2行目') && str_contains($errors[1], '3行目'));
    }

    public function test_screen_shows_update_options_and_progress(): void
    {
        $this->actingAs($this->admin)->get(route('admin.characters.csv-import.create'))
            ->assertOk()
            ->assertSee('既存キャラクターの更新設定')
            ->assertSee('タグだけ更新')
            ->assertSee('id="csv-progress"', false)
            ->assertSee(json_encode(route('admin.characters.csv-import.process')), false);
    }

    // ---------------- 進み具合を表示しながらの取り込み ----------------

    public function test_chunked_import_processes_all_rows_with_correct_line_numbers(): void
    {
        Storage::fake('local');
        $rows = [['character_id', 'work_id', 'name']];
        for ($i = 1; $i <= 120; $i++) {
            $rows[] = ['', $this->work->id, $i === 77 ? '' : "キャラ{$i}"]; // 77番目（CSVの78行目）はエラー
        }

        $prepared = $this->actingAs($this->admin)
            ->postJson(route('admin.characters.csv-import.prepare'), [
                'csv_file' => $this->csv($rows), 'default_status' => 'draft',
                'update_mode' => 'all', 'blank_value_mode' => 'keep',
            ])->assertOk()->json();
        $this->assertSame(120, $prepared['total']);
        $this->assertSame(50, $prepared['chunk_size']);

        $offset = 0; $calls = 0; $created = 0; $errors = [];
        do {
            $r = $this->actingAs($this->admin)
                ->postJson(route('admin.characters.csv-import.process'), ['token' => $prepared['token'], 'offset' => $offset])
                ->assertOk()->json();
            $created += $r['created']; $errors = array_merge($errors, $r['errors']);
            $offset = $r['next_offset']; $calls++;
        } while (! $r['done'] && $calls < 10);

        $this->assertSame(3, $calls);
        $this->assertSame(119, $created);
        $this->assertSame(['78行目: name は必須です。'], $errors);
        $this->assertSame(120, Character::where('name', 'like', 'キャラ%')->count() + 1);
        $this->assertSame([], Storage::disk('local')->files('csv-imports'), '終わったら一時ファイルを消す');

        // 終わったトークンはもう使えない
        $this->actingAs($this->admin)
            ->postJson(route('admin.characters.csv-import.process'), ['token' => $prepared['token'], 'offset' => 0])
            ->assertStatus(410);
    }

    public function test_chunked_import_token_belongs_to_the_uploader(): void
    {
        Storage::fake('local');
        $prepared = $this->actingAs($this->admin)
            ->postJson(route('admin.characters.csv-import.prepare'), ['csv_file' => $this->csv([['character_id', 'work_id', 'name'], ['', $this->work->id, 'X']])])
            ->json();

        $other = User::factory()->create(['status' => 'active']);
        $other->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($other)
            ->postJson(route('admin.characters.csv-import.process'), ['token' => $prepared['token'], 'offset' => 0])
            ->assertStatus(410);
    }

    public function test_chunked_prepare_validates_file(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.characters.csv-import.prepare'), [])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'CSVファイル'));
        $this->actingAs($this->admin)->postJson(route('admin.characters.csv-import.process'), ['token' => 'x'])
            ->assertStatus(422);
        $staff = User::factory()->create(['status' => 'active', 'is_super_admin' => false]);
        $this->actingAs($staff)->postJson(route('admin.characters.csv-import.prepare'), [])->assertStatus(403);
    }

    public function test_header_error_stops_on_first_chunk(): void
    {
        Storage::fake('local');
        $prepared = $this->actingAs($this->admin)
            ->postJson(route('admin.characters.csv-import.prepare'), ['csv_file' => $this->csv([['foo', 'bar'], ['1', '2']]), 'update_mode' => 'all'])
            ->json();
        $r = $this->actingAs($this->admin)
            ->postJson(route('admin.characters.csv-import.process'), ['token' => $prepared['token'], 'offset' => 0])
            ->assertOk()->json();
        $this->assertTrue($r['done']);
        $this->assertStringContainsString('必須ヘッダーが不足しています', $r['errors'][0]);
    }
}
