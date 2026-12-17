<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * トップページCMS：人気作品・ピックアップに表示する作品（手動選択）
     */
    public function up(): void
    {
        Schema::create('home_featured_works', function (Blueprint $table): void {
            $table->id();
            $table->string('section', 20)->comment('popular=人気作品 / pickup=ピックアップ');
            $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['section', 'work_id']);
            $table->index(['section', 'is_visible', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_featured_works');
    }
};
