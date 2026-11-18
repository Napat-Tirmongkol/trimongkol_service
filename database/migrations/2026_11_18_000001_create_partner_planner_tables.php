<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            Schema::create('partner_planner_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('partner_name', 80)->default('ที่รัก');
                $table->string('planner_title', 120)->default('My Sweet Daily Planner');
                $table->string('theme_preset', 30)->default('blossom');
                $table->string('pin_hash', 255)->nullable();
                $table->string('magic_token_hash', 64)->nullable();
                $table->text('allowed_google_emails')->nullable();
                $table->unsignedInteger('auth_version')->default(1);
                $table->boolean('share_folk_shifts')->default(true);
                $table->boolean('share_cycle_care_hint')->default(false);
                $table->unsignedSmallInteger('water_goal_ml')->default(2000);
                $table->decimal('monthly_budget_limit', 12, 2)->nullable();
                $table->unsignedTinyInteger('cycle_length_days')->default(28);
                $table->unsignedTinyInteger('period_length_days')->default(5);
                $table->date('last_period_start')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('partner_planner_items')) {
            Schema::create('partner_planner_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')
                    ->constrained('partner_planner_profiles')
                    ->cascadeOnDelete();
                $table->date('plan_date')->nullable();
                $table->string('item_type', 24)->default('todo'); // todo, timeblock, appointment, reminder
                $table->string('title', 180);
                $table->text('notes')->nullable();
                $table->string('category', 32)->default('personal');
                $table->string('color_tag', 24)->default('rose');
                $table->string('start_time', 5)->nullable(); // HH:MM
                $table->string('end_time', 5)->nullable();   // HH:MM
                $table->string('location', 180)->nullable();
                $table->boolean('is_top_priority')->default(false);
                $table->unsignedTinyInteger('priority_rank')->nullable();
                $table->boolean('is_done')->default(false);
                $table->timestamp('done_at')->nullable();
                $table->boolean('share_with_folk')->default(false);
                $table->unsignedSmallInteger('reminder_minutes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['profile_id', 'plan_date']);
                $table->index(['profile_id', 'share_with_folk', 'plan_date'], 'pp_items_shared_idx');
            });
        }

        if (! Schema::hasTable('partner_planner_habits')) {
            Schema::create('partner_planner_habits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')
                    ->constrained('partner_planner_profiles')
                    ->cascadeOnDelete();
                $table->string('title', 100);
                $table->string('icon', 16)->default('✨');
                $table->string('color_tag', 24)->default('lavender');
                $table->unsignedTinyInteger('target_days_per_week')->default(7);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['profile_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('partner_planner_habit_logs')) {
            Schema::create('partner_planner_habit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('habit_id')
                    ->constrained('partner_planner_habits')
                    ->cascadeOnDelete();
                $table->date('log_date');
                $table->boolean('completed')->default(true);
                $table->timestamps();

                $table->unique(['habit_id', 'log_date']);
            });
        }

        if (! Schema::hasTable('partner_planner_daily_logs')) {
            Schema::create('partner_planner_daily_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')
                    ->constrained('partner_planner_profiles')
                    ->cascadeOnDelete();
                $table->date('log_date');
                $table->string('mood', 24)->nullable();
                $table->unsignedTinyInteger('energy_level')->nullable();
                $table->unsignedSmallInteger('water_ml')->default(0);
                $table->decimal('sleep_hours', 4, 1)->nullable();
                $table->text('diary_text')->nullable();
                $table->string('gratitude_text', 255)->nullable();
                $table->string('period_flow', 16)->nullable(); // none, spotting, light, medium, heavy
                $table->json('symptoms')->nullable();
                $table->timestamps();

                $table->unique(['profile_id', 'log_date']);
            });
        }

        if (! Schema::hasTable('partner_planner_expenses')) {
            Schema::create('partner_planner_expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')
                    ->constrained('partner_planner_profiles')
                    ->cascadeOnDelete();
                $table->date('entry_date');
                $table->string('type', 16)->default('expense'); // expense, income
                $table->decimal('amount', 10, 2);
                $table->string('category', 32)->default('food');
                $table->string('title', 160);
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->index(['profile_id', 'entry_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_planner_expenses');
        Schema::dropIfExists('partner_planner_daily_logs');
        Schema::dropIfExists('partner_planner_habit_logs');
        Schema::dropIfExists('partner_planner_habits');
        Schema::dropIfExists('partner_planner_items');
        Schema::dropIfExists('partner_planner_profiles');
    }
};
