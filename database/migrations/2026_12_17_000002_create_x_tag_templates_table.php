<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * X 投稿用の定型タグ（見出しタグ【作品情報】／ハッシュタグ #夢女子 など）
     */
    public function up(): void
    {
        Schema::create('x_tag_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('position', 10)->comment('head=見出しタグ（【お知らせ】の後ろ） / tail=ハッシュタグ（最後の行）');
            $table->string('text', 200);
            $table->boolean('is_default')->default(false)->comment('投稿画面を開いたとき最初からチェック');
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['position', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('x_tag_templates');
    }
};
