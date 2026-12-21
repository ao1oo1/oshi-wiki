<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * キャラクターの「表示順」（トップページ等の作品カードでの並び順）。
 * 任意入力。数字が小さいほど上に表示し、未入力はキャラクターIDの小さい順で後ろに並ぶ。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('characters', 'display_order')) {
            return;
        }

        Schema::table('characters', function (Blueprint $table) {
            $table->unsignedInteger('display_order')->nullable()->after('status');
            $table->index('display_order');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('characters', 'display_order')) {
            return;
        }

        Schema::table('characters', function (Blueprint $table) {
            $table->dropIndex(['display_order']);
            $table->dropColumn('display_order');
        });
    }
};
