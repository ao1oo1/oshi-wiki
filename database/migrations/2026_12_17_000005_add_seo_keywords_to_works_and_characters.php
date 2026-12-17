<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SEOキーワード（作品・キャラクター）
     * seo_title / seo_description は 2026_08_04 に追加済み。ここでは keywords を追加する
     */
    public function up(): void
    {
        foreach (['works', 'characters'] as $table) {
            if (! Schema::hasColumn($table, 'seo_keywords')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->text('seo_keywords')->nullable()->after('seo_description')->comment('SEOキーワード（カンマ・読点・改行区切り）');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['works', 'characters'] as $table) {
            if (Schema::hasColumn($table, 'seo_keywords')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->dropColumn('seo_keywords');
                });
            }
        }
    }
};
