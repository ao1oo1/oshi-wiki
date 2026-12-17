<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * キャラクターの CV（キャラクターボイス・吹き替え声優）
     * リメイク・シーズン・媒体で変わることがあるため自由入力（複数行可）
     * 例：アニメ1期は〇〇〇〇。2期より〇〇〇〇。ゲーム版は〇〇〇〇。
     */
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->text('voice_actors')->nullable()->after('name_english')->comment('CV（声優）。シーズン・媒体ごとの違いも自由入力');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->dropColumn('voice_actors');
        });
    }
};
