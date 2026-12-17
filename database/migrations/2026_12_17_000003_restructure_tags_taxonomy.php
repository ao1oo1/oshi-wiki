<?php

use App\Support\TagTaxonomy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * タグの整理
     * - 種別（type）を固定値（genre / character / relationship / meta / other）に統一
     *   以前の値は legacy_type に残す（ロールバック時に復元）
     * - 特徴を詳しく入れるためのカラムを追加
     * - 作品・キャラクターとの紐づけごとの補足（note）を追加
     */
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table): void {
            $table->string('legacy_type', 255)->nullable()->after('type')->comment('整理前の種別（自由入力だった値）');
            $table->string('subcategory', 30)->nullable()->after('legacy_type')->comment('小分類（種別ごとに固定）');
            $table->string('applies_to', 20)->default('both')->after('subcategory')->comment('both / works / characters');
            $table->string('reading', 255)->nullable()->after('name')->comment('よみがな');
            $table->text('aliases')->nullable()->after('reading')->comment('別名・表記ゆれ（改行区切り）');
            $table->string('summary', 255)->nullable()->after('applies_to')->comment('短い説明（一覧用）');
            $table->text('writing_notes')->nullable()->after('description')->comment('二次創作で使うときのポイント・注意');
            $table->unsignedInteger('sort_order')->default(0)->after('writing_notes');

            $table->index(['type', 'subcategory']);
            $table->index('applies_to');
            $table->index('reading');
        });

        Schema::table('character_tag', function (Blueprint $table): void {
            $table->string('note', 255)->nullable()->comment('このキャラクターに付けた理由・補足');
        });
        Schema::table('tag_work', function (Blueprint $table): void {
            $table->string('note', 255)->nullable()->comment('この作品に付けた理由・補足');
        });

        // 既存データの移行（削除済みのタグも含む）
        $workTagIds = DB::table('tag_work')->distinct()->pluck('tag_id')->flip();
        $characterTagIds = DB::table('character_tag')->distinct()->pluck('tag_id')->flip();

        DB::table('tags')->orderBy('id')->select(['id', 'type'])->chunkById(500, function ($tags) use ($workTagIds, $characterTagIds): void {
            foreach ($tags as $tag) {
                $type = TagTaxonomy::resolveTypeOrOther($tag->type);

                $onWorks = $workTagIds->has($tag->id);
                $onCharacters = $characterTagIds->has($tag->id);
                $appliesTo = match (true) {
                    $onWorks && ! $onCharacters => TagTaxonomy::APPLIES_WORKS,
                    $onCharacters && ! $onWorks => TagTaxonomy::APPLIES_CHARACTERS,
                    $onWorks && $onCharacters => TagTaxonomy::APPLIES_BOTH,
                    default => TagTaxonomy::defaultAppliesTo($type),
                };

                DB::table('tags')->where('id', $tag->id)->update([
                    'legacy_type' => $tag->type,
                    'type' => $type,
                    'subcategory' => TagTaxonomy::subcategoryHintFor($tag->type, $type),
                    'applies_to' => $appliesTo,
                ]);
            }
        });
    }

    public function down(): void
    {
        // 種別を整理前の値に戻す
        DB::table('tags')->whereNotNull('legacy_type')->update(['type' => DB::raw('legacy_type')]);

        Schema::table('tag_work', function (Blueprint $table): void {
            $table->dropColumn('note');
        });
        Schema::table('character_tag', function (Blueprint $table): void {
            $table->dropColumn('note');
        });
        Schema::table('tags', function (Blueprint $table): void {
            $table->dropIndex(['type', 'subcategory']);
            $table->dropIndex(['applies_to']);
            $table->dropIndex(['reading']);
            $table->dropColumn(['legacy_type', 'subcategory', 'applies_to', 'reading', 'aliases', 'summary', 'writing_notes', 'sort_order']);
        });
    }
};
