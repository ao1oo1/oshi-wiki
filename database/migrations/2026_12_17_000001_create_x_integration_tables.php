<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * X（旧Twitter）連携：接続情報（1行のみ）と投稿履歴
     * トークン・シークレットは APP_KEY で暗号化して保存する
     */
    public function up(): void
    {
        Schema::create('x_integrations', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 255)->nullable();
            $table->text('client_secret')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('x_user_id', 64)->nullable();
            $table->string('x_username', 100)->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('x_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('home_news_id')->nullable()->constrained('home_news')->nullOnDelete();
            $table->text('text');
            $table->boolean('has_url')->default(false);
            $table->string('status', 20)->comment('posted / failed');
            $table->string('x_post_id', 64)->nullable();
            $table->string('x_username', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->decimal('estimated_cost_usd', 8, 3)->default(0);
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['home_news_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('x_posts');
        Schema::dropIfExists('x_integrations');
    }
};
