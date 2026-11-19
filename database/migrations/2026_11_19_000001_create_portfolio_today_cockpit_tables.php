<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portfolio_habits')) {
            Schema::create('portfolio_habits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('title', 160);
                $table->string('icon', 16)->default('✨');
                $table->string('category', 32)->default('personal');
                $table->unsignedSmallInteger('exp_reward')->default(15);
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->index(['user_id', 'is_active', 'sort_order']);
            });
        }

        if (! Schema::hasTable('portfolio_habit_logs')) {
            Schema::create('portfolio_habit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('habit_id')->constrained('portfolio_habits')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->date('log_date');
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->unique(['habit_id', 'log_date']);
                $table->index(['user_id', 'log_date']);
            });
        }

        if (! Schema::hasTable('portfolio_daily_checkins')) {
            Schema::create('portfolio_daily_checkins', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('checkin_date');
                $table->unsignedTinyInteger('mood_score')->nullable();
                $table->unsignedTinyInteger('energy_score')->nullable();
                $table->json('context_tags')->nullable();
                $table->string('top_focus', 255)->nullable();
                $table->text('gratitude')->nullable();
                $table->text('on_your_mind')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'checkin_date']);
                $table->index(['user_id', 'checkin_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_daily_checkins');
        Schema::dropIfExists('portfolio_habit_logs');
        Schema::dropIfExists('portfolio_habits');
    }
};
