<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * トップページCMS：NEWS（お知らせ）
     */
    public function up(): void
    {
        Schema::create('home_news', function (Blueprint $table): void {
            $table->id();
            $table->date('display_date');
            $table->string('body', 255);
            $table->string('link_url', 2000)->nullable();
            $table->boolean('is_visible')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_visible', 'display_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_news');
    }
};
