<?php

namespace Tests\Feature\Seo;

use App\Models\Character;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EntitySeoFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->refresh();
    }

    private function metaContent(string $html, string $name): ?string
    {
        return preg_match('/<meta\s+name="'.$name.'"\s+content="([^"]*)"/u', $html, $m)
            || preg_match('/<meta[^>]*name="'.$name.'"[^>]*content="([^"]*)"/us', $html, $m)
            ? html_entity_decode($m[1]) : null;
    }

    private function title(string $html): string
    {
        preg_match('/<title>(.*?)<\/title>/us', $html, $m);

        return html_entity_decode(trim($m[1] ?? ''));
    }

    // ---------------- キャラクター ----------------

    public function test_character_seo_is_saved_from_admin_and_used_on_public_page(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['title' => 'SEO作品', 'status' => 'published']);
        $chara = Character::factory()->create(['work_id' => $work->id, 'name' => 'SEO子', 'status' => 'published']);

        // 編集画面にSEO欄と、空欄時の自動タイトルが出る
        $this->actingAs($admin)->get(route('admin.characters.edit', $chara))
            ->assertOk()->assertSee('SEO設定（検索結果での表示）')->assertSee('空欄の場合：SEO子｜', false);

        $this->actingAs($admin)->put(route('admin.characters.update', $chara), [
            'work_id' => $work->id, 'name' => 'SEO子', 'status' => 'published',
            'seo_title' => 'SEO子のプロフィールまとめ',
            'seo_description' => 'SEO子の口調や一人称をまとめたページです。',
            'seo_keywords' => 'SEO子 口調, SEO子 一人称',
        ])->assertSessionHasNoErrors();

        $chara->refresh();
        $this->assertSame('SEO子のプロフィールまとめ', $chara->seo_title);

        $html = $this->get(route('public.characters.show', $chara))->assertOk()->getContent();
        $this->assertStringContainsString('SEO子のプロフィールまとめ', $this->title($html));
        $this->assertSame('SEO子の口調や一人称をまとめたページです。', $this->metaContent($html, 'description'));
        $this->assertStringStartsWith('SEO子 口調,SEO子 一人称', (string) $this->metaContent($html, 'keywords'));
    }

    public function test_blank_character_seo_uses_automatic_values(): void
    {
        $work = Work::factory()->create(['title' => '自動作品', 'status' => 'published']);
        $chara = Character::factory()->create(['work_id' => $work->id, 'name' => '自動子', 'status' => 'published', 'seo_title' => null]);

        $html = $this->get(route('public.characters.show', $chara))->assertOk()->getContent();
        $this->assertStringContainsString('自動子｜', $this->title($html));
    }

    public function test_character_seo_validation(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['status' => 'published']);

        $this->actingAs($admin)->post(route('admin.characters.store'), [
            'work_id' => $work->id, 'name' => '長すぎ', 'status' => 'draft',
            'seo_title' => str_repeat('あ', 256), 'seo_description' => str_repeat('あ', 321),
        ])->assertSessionHasErrors(['seo_title', 'seo_description']);
    }

    public function test_character_csv_imports_and_exports_seo(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['status' => 'published']);
        $chara = Character::factory()->create(['work_id' => $work->id, 'name' => '元の名前', 'status' => 'published']);

        $csv = "character_id,name,seo_title,seo_description,seo_keywords\n{$chara->id},変えない,CSVのSEOタイトル,CSVのSEO説明,\"a, b\"\n";
        $this->actingAs($admin)->post(route('admin.characters.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('c.csv', $csv),
            'update_mode' => 'selected', 'update_fields' => ['seo_title', 'seo_description', 'seo_keywords'],
        ])->assertSessionHas('csv_errors', []);

        $chara->refresh();
        $this->assertSame(['元の名前', 'CSVのSEOタイトル', 'CSVのSEO説明', 'a, b'], [$chara->name, $chara->seo_title, $chara->seo_description, $chara->seo_keywords]);

        $export = $this->actingAs($admin)->get(route('admin.characters.csv-export'))->assertOk();
        $content = $export->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $export->streamedContent() : $export->getContent();
        $this->assertStringContainsString('seo_title', $content);
        $this->assertStringContainsString('CSVのSEOタイトル', $content);

        $this->actingAs($admin)->get(route('admin.characters.csv-import.create'))->assertSee('H. SEO');
    }

    // ---------------- 作品 ----------------

    public function test_work_seo_is_saved_from_admin_and_used_on_public_page(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['title' => 'SEOテスト作品', 'status' => 'published']);

        $this->actingAs($admin)->get(route('admin.works.edit', $work))
            ->assertOk()->assertSee('SEO設定（検索結果での表示）')->assertSee('空欄の場合：', false);

        $this->actingAs($admin)->put(route('admin.works.update', $work), [
            'title' => 'SEOテスト作品', 'status' => 'published',
            'seo_title' => '作品のSEOタイトル', 'seo_description' => '作品のSEO説明文です。', 'seo_keywords' => '作品 略称',
        ])->assertSessionHasNoErrors();

        $html = $this->get(route('public.works.show', $work->refresh()))->assertOk()->getContent();
        $this->assertStringContainsString('作品のSEOタイトル', $this->title($html));
        $this->assertSame('作品のSEO説明文です。', $this->metaContent($html, 'description'));
        $this->assertStringStartsWith('作品 略称', (string) $this->metaContent($html, 'keywords'));
    }

    public function test_work_csv_import_now_saves_seo(): void
    {
        $admin = $this->admin();
        $work = Work::factory()->create(['title' => 'CSV作品', 'status' => 'published']);

        $csv = "work_id,title,seo_title,seo_description,seo_keywords\n{$work->id},CSV作品,CSVの作品SEO,CSVの作品説明,略称\n";
        $this->actingAs($admin)->post(route('admin.works.csv-import.store'), [
            'csv_file' => UploadedFile::fake()->createWithContent('w.csv', $csv),
            'update_mode' => 'selected', 'update_fields' => ['seo_title', 'seo_description', 'seo_keywords'],
        ])->assertSessionHas('csv_errors', []);

        $work->refresh();
        $this->assertSame(['CSVの作品SEO', 'CSVの作品説明', '略称'], [$work->seo_title, $work->seo_description, $work->seo_keywords]);
    }
}
