<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 本番データの移行（種別の整理）とロールバックの確認
 */
class TagTaxonomyMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const PATH = 'database/migrations/2026_12_17_000003_restructure_tags_taxonomy.php';

    public function test_existing_types_are_migrated_and_can_be_rolled_back(): void
    {
        // 移行前の状態に戻してから、以前の自由入力の値でデータを作る
        Artisan::call('migrate:rollback', ['--path' => self::PATH, '--force' => true]);
        $this->assertFalse(Schema::hasColumn('tags', 'legacy_type'));

        $now = now();
        $make = function (string $name, ?string $type, bool $deleted = false) use ($now): int {
            return DB::table('tags')->insertGetId([
                'name' => $name, 'slug' => 'slug-'.md5($name), 'type' => $type, 'status' => 'published',
                'created_at' => $now, 'updated_at' => $now, 'deleted_at' => $deleted ? $now : null,
            ]);
        };
        $ids = [
            'genre' => $make('学園', 'genre'),
            'shozoku' => $make('生徒会', '所属'),
            'general' => $make('一般', 'general'),
            'work' => $make('作品向け', 'work'),
            'unknown' => $make('謎', '謎の分類'),
            'meta' => $make('一人称あり', 'meta', true),
            'char_unused' => $make('敬語', 'character'),
        ];

        $workId = DB::table('works')->insertGetId(['title' => 'W', 'slug' => 'w-'.uniqid(), 'status' => 'published', 'created_at' => $now, 'updated_at' => $now]);
        $charId = DB::table('characters')->insertGetId(['work_id' => $workId, 'name' => 'C', 'status' => 'published', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('tag_work')->insert(['tag_id' => $ids['genre'], 'work_id' => $workId]);
        DB::table('character_tag')->insert(['tag_id' => $ids['genre'], 'character_id' => $charId]);
        DB::table('tag_work')->insert(['tag_id' => $ids['work'], 'work_id' => $workId]);
        DB::table('character_tag')->insert(['tag_id' => $ids['shozoku'], 'character_id' => $charId]);

        Artisan::call('migrate', ['--path' => self::PATH, '--force' => true]);

        $row = fn (string $key) => DB::table('tags')->where('id', $ids[$key])->first();
        $this->assertSame(['genre', 'genre', 'both'], [$row('genre')->type, $row('genre')->legacy_type, $row('genre')->applies_to]);
        $this->assertSame(['character', '所属', 'affiliation', 'characters'], [$row('shozoku')->type, $row('shozoku')->legacy_type, $row('shozoku')->subcategory, $row('shozoku')->applies_to]);
        $this->assertSame(['other', 'general'], [$row('general')->type, $row('general')->legacy_type]);
        $this->assertSame(['genre', 'works'], [$row('work')->type, $row('work')->applies_to]);
        $this->assertSame(['other', '謎の分類'], [$row('unknown')->type, $row('unknown')->legacy_type]);
        $this->assertSame('meta', $row('meta')->type, '削除済みのタグも移行する');
        $this->assertSame('characters', $row('char_unused')->applies_to, '未使用のタグは種類から決める');
        $this->assertTrue(Schema::hasColumn('character_tag', 'note'));
        $this->assertTrue(Schema::hasColumn('tag_work', 'note'));

        // ロールバックすると元の値に戻る
        Artisan::call('migrate:rollback', ['--path' => self::PATH, '--force' => true]);
        $this->assertSame('所属', $row('shozoku')->type);
        $this->assertSame('謎の分類', $row('unknown')->type);
        $this->assertSame('general', $row('general')->type);
        $this->assertFalse(Schema::hasColumn('character_tag', 'note'));

        Artisan::call('migrate', ['--path' => self::PATH, '--force' => true]); // 後片付け
    }
}
