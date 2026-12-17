<?php

namespace Tests\Feature\Seo;

use App\Models\Character;
use App\Models\User;
use App\Models\Work;
use App\Services\CharacterCsvImportService;
use App\Services\WorkCsvImportService;
use App\Support\WorkCsvUpdateOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SeoKeywordsStructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_seo_keywords_columns_exist_and_seo_fields_are_fillable(): void
    {
        $this->assertTrue(Schema::hasColumn('works', 'seo_keywords'));
        $this->assertTrue(Schema::hasColumn('characters', 'seo_keywords'));

        $work = Work::factory()->create(['status' => 'published']);
        $work->update([
            'seo_title' => '作品SEOタイトル',
            'seo_description' => '作品SEO説明',
            'seo_keywords' => 'キャラA 声優,キャラA 身長',
        ]);

        $this->assertDatabaseHas('works', [
            'id' => $work->id,
            'seo_title' => '作品SEOタイトル',
            'seo_description' => '作品SEO説明',
            'seo_keywords' => 'キャラA 声優,キャラA 身長',
        ]);

        $character = Character::factory()->create(['status' => 'published']);
        $character->update([
            'seo_title' => 'キャラSEOタイトル',
            'seo_keywords' => 'キャラA 部活',
        ]);

        $this->assertDatabaseHas('characters', [
            'id' => $character->id,
            'seo_title' => 'キャラSEOタイトル',
            'seo_keywords' => 'キャラA 部活',
        ]);
    }

    public function test_work_csv_import_saves_seo_columns(): void
    {
        $path = $this->csv([
            ['title', 'status', 'seo_title', 'seo_description', 'seo_keywords'],
            ['CSV作品', 'published', 'CSV作品の登場人物一覧', 'CSV作品の説明文です。', 'CSV作品 キャラクター,主人公 声優'],
        ]);

        app(WorkCsvImportService::class)->import(
            $path,
            'draft',
            WorkCsvUpdateOptions::legacyImportDefaults()
        );

        $this->assertDatabaseHas('works', [
            'title' => 'CSV作品',
            'seo_title' => 'CSV作品の登場人物一覧',
            'seo_description' => 'CSV作品の説明文です。',
            'seo_keywords' => 'CSV作品 キャラクター,主人公 声優',
        ]);
    }

    public function test_character_csv_import_saves_seo_columns(): void
    {
        $work = Work::factory()->create(['status' => 'published']);

        $path = $this->csv([
            ['work_id', 'character_name', 'seo_title', 'seo_description', 'seo_keywords'],
            [$work->id, 'CSVキャラ', 'CSVキャラのプロフィール', 'CSVキャラの説明です。', 'CSVキャラ 身長,CSVキャラ 部活'],
        ]);

        $result = app(CharacterCsvImportService::class)->import($path, null, 'published');

        $this->assertSame([], $result['errors']);
        $this->assertDatabaseHas('characters', [
            'name' => 'CSVキャラ',
            'seo_title' => 'CSVキャラのプロフィール',
            'seo_description' => 'CSVキャラの説明です。',
            'seo_keywords' => 'CSVキャラ 身長,CSVキャラ 部活',
        ]);
    }

    public function test_character_page_uses_seo_fields_and_renders_faq_structured_data(): void
    {
        $work = Work::factory()->create([
            'title' => '青道物語',
            'status' => 'published',
        ]);

        $character = Character::factory()->create([
            'work_id' => $work->id,
            'name' => '沢村栄純',
            'status' => 'published',
            'height' => '174cm',
            'birthday' => '公式未公表',
            'affiliation' => '青道高校野球部',
            'school_grade_class' => '1年C組',
            'voice_actors' => '逢坂良太',
            'seo_title' => '沢村栄純のプロフィール｜身長・性格まとめ',
            'seo_description' => '青道高校野球部の投手、沢村栄純のプロフィールです。身長や所属、口調をまとめています。',
            'seo_keywords' => '沢村栄純 部活,沢村栄純 身長,沢村栄純 声優',
        ]);
        $character->linkedWorks()->syncWithoutDetaching([
            $work->id => ['is_primary' => true],
        ]);

        $response = $this->get(route('public.characters.show', $character));

        $response
            ->assertOk()
            ->assertSee('<title>沢村栄純のプロフィール｜身長・性格まとめ</title>', false)
            ->assertSee('<meta property="og:title" content="沢村栄純のプロフィール｜身長・性格まとめ">', false)
            ->assertSee('沢村栄純の身長は？')
            ->assertSee('沢村栄純の身長は174cmです。')
            ->assertSee('沢村栄純の部活は？')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('沢村栄純の声優は誰？')
            ->assertSee('沢村栄純の声優は逢坂良太です。')
            ->assertDontSee('沢村栄純の誕生日はいつ？');

        $this->assertStringContainsString(
            '沢村栄純 部活',
            (string) $response->getContent()
        );
    }

    public function test_super_admin_sees_seo_coverage_and_can_export_audit(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        Work::factory()->create([
            'title' => 'SEO未設定作品',
            'status' => 'published',
            'seo_title' => null,
        ]);

        $this->actingAs($user)
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertSee('ページ別SEOの入力状況')
            ->assertSee('要対応ページ')
            ->assertSee('SEO未設定作品');

        $export = $this->actingAs($user)
            ->get(route('admin.analytics.seo.export', ['only_issues' => 1]));

        $export->assertOk();
        $this->assertStringContainsString('SEOタイトル未設定', $export->streamedContent());
    }

    public function test_non_super_admin_cannot_export_seo_audit(): void
    {
        $user = User::factory()->create([
            'is_super_admin' => false,
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get(route('admin.analytics.seo.export'))
            ->assertForbidden();
    }

    private function csv(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'seo-csv-');
        $handle = fopen($path, 'wb');
        fwrite($handle, "\xEF\xBB\xBF");

        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }

        fclose($handle);

        return $path;
    }
}
