<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portfolio_youtube_channels')) {
            Schema::create('portfolio_youtube_channels', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('channel_id', 64);
                $table->string('name', 255);
                $table->string('handle', 120)->nullable();
                $table->string('channel_url', 500);
                $table->string('avatar_url', 500)->nullable();
                $table->string('discord_webhook_url', 500)->nullable();
                $table->string('custom_message', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('ignore_shorts')->default(false);
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamp('last_notified_at')->nullable();
                $table->unsignedSmallInteger('fail_count')->default(0);
                $table->string('last_error', 500)->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'channel_id']);
                $table->index(['is_active', 'last_checked_at']);
            });
        }

        if (! Schema::hasTable('portfolio_youtube_videos')) {
            Schema::create('portfolio_youtube_videos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('youtube_channel_id')
                    ->constrained('portfolio_youtube_channels')
                    ->cascadeOnDelete();
                $table->string('video_id', 32);
                $table->string('title', 500);
                $table->string('url', 500);
                $table->string('thumbnail_url', 500)->nullable();
                $table->boolean('is_short')->default(false);
                $table->timestamp('published_at')->nullable();
                $table->boolean('was_notified')->default(false);
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                $table->unique(['youtube_channel_id', 'video_id']);
                $table->index(['youtube_channel_id', 'published_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_youtube_videos');
        Schema::dropIfExists('portfolio_youtube_channels');
    }
};
