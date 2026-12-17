<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['works', 'characters'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                if (! Schema::hasColumn($table, 'seo_keywords')) {
                    $blueprint->text('seo_keywords')
                        ->nullable()
                        ->after('seo_description');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['works', 'characters'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                if (Schema::hasColumn($table, 'seo_keywords')) {
                    $blueprint->dropColumn('seo_keywords');
                }
            });
        }
    }
};
