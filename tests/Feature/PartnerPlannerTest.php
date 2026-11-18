<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePartnerPlannerAccess;
use App\Models\PartnerPlanner\PlannerDailyLog;
use App\Models\PartnerPlanner\PlannerExpense;
use App\Models\PartnerPlanner\PlannerHabit;
use App\Models\PartnerPlanner\PlannerItem;
use App\Models\PartnerPlanner\PlannerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PartnerPlannerTest extends TestCase
{
    use RefreshDatabase;

    private function createOwnerAndProfile(string $pin = '1234'): array
    {
        $allowed = (array) config('portfolio.allowed_emails', ['napatnom@gmail.com']);
        $email = $allowed[0] ?? 'napatnom@gmail.com';
        $owner = User::factory()->create(['email' => $email, 'name' => 'Folk']);

        $profile = PlannerProfile::create([
            'user_id' => $owner->id,
            'partner_name' => 'มายด์',
            'planner_title' => 'Mind Sweet Planner',
            'theme_preset' => 'blossom',
            'pin_hash' => Hash::make($pin),
            'auth_version' => 1,
            'share_folk_shifts' => true,
            'share_cycle_care_hint' => false,
            'water_goal_ml' => 2000,
            'cycle_length_days' => 28,
            'period_length_days' => 5,
        ]);

        return [$owner, $profile];
    }

    public function test_guest_is_redirected_to_partner_login_and_json_gets_401(): void
    {
        $this->get('/daily-planner')
            ->assertRedirect(route('partner-planner.login'));

        $this->postJson('/daily-planner/water', ['log_date' => '2026-11-18', 'delta_ml' => 250])
            ->assertStatus(401);
    }

    public function test_pin_login_unlocks_planner_but_keeps_portfolio_isolated(): void
    {
        [, $profile] = $this->createOwnerAndProfile('2468');

        $this->post('/daily-planner/auth/pin', ['pin' => '0000'])
            ->assertSessionHas('error');

        $login = $this->post('/daily-planner/auth/pin', ['pin' => '2468', 'remember' => '1']);
        $login->assertRedirect(route('partner-planner.index'));
        $login->assertCookie(EnsurePartnerPlannerAccess::DEVICE_COOKIE);

        $this->get('/daily-planner')
            ->assertStatus(200)
            ->assertSee('Mind Sweet Planner', false)
            ->assertSee('/daily-planner/manifest.webmanifest', false);

        // Partner session must NOT grant access to Folk's financial portfolio
        $this->get('/portfolio/budget')
            ->assertRedirect(route('portfolio.login'));
    }

    public function test_magic_link_unlocks_and_revoke_devices_invalidates_it(): void
    {
        [$owner, $profile] = $this->createOwnerAndProfile('2468');

        $res = $this->actingAs($owner)
            ->post(route('portfolio.partner-planner.magic-link'));

        $res->assertRedirect(route('portfolio.partner-planner.index'))
            ->assertSessionHas('magic_link_url');

        $magicUrl = session('magic_link_url');
        $path = parse_url($magicUrl, PHP_URL_PATH);

        // Unauthenticated partner opens magic link
        auth()->logout();
        $this->get($path)->assertRedirect(route('partner-planner.index'));
        $this->get('/daily-planner')->assertStatus(200);

        // Owner revokes all devices and magic links
        $this->actingAs($owner)->post(route('portfolio.partner-planner.revoke'));
        $this->get($path)->assertRedirect(route('partner-planner.login'));
    }

    public function test_planner_crud_top3_cap_and_privacy_isolation_from_portfolio(): void
    {
        [$owner, $profile] = $this->createOwnerAndProfile('1122');

        $this->post('/daily-planner/auth/pin', ['pin' => '1122']);

        // Create 3 top priorities -> succeeds
        foreach ([1, 2, 3] as $n) {
            $this->postJson('/daily-planner/items', [
                'plan_date' => '2026-11-18',
                'item_type' => 'todo',
                'title' => "Priority {$n}",
                'is_top_priority' => true,
            ])->assertStatus(200)->assertJsonPath('success', true);
        }

        // 4th top priority is capped
        $this->postJson('/daily-planner/items', [
            'plan_date' => '2026-11-18',
            'item_type' => 'todo',
            'title' => 'Priority 4',
            'is_top_priority' => true,
        ])->assertStatus(422);

        // Create 1 private item and 1 shared item
        $this->post('/daily-planner/items', [
            'plan_date' => '2026-11-18',
            'item_type' => 'timeblock',
            'title' => 'Secret Hair Appointment',
            'start_time' => '10:00',
            'end_time' => '11:30',
            'share_with_folk' => '0',
        ]);

        $this->post('/daily-planner/items', [
            'plan_date' => '2026-11-18',
            'item_type' => 'appointment',
            'title' => 'Dinner Date Together',
            'start_time' => '19:00',
            'end_time' => '21:00',
            'share_with_folk' => '1',
        ]);

        // Save private diary
        $this->post('/daily-planner/daily-log', [
            'log_date' => '2026-11-18',
            'mood' => 'happy',
            'diary_text' => 'Super secret personal diary text',
            'period_flow' => 'light',
            'mark_period_start' => '1',
        ]);

        // Folk views /portfolio/partner-planner -> sees ONLY shared item, NEVER unshared or diary
        $portfolioView = $this->actingAs($owner)->get(route('portfolio.partner-planner.index'));
        $portfolioView->assertStatus(200)
            ->assertSee('Dinner Date Together', false)
            ->assertDontSee('Secret Hair Appointment', false)
            ->assertDontSee('Super secret personal diary text', false);
    }

    public function test_habits_water_expenses_and_manifest_work_end_to_end(): void
    {
        [, $profile] = $this->createOwnerAndProfile('3344');
        $this->post('/daily-planner/auth/pin', ['pin' => '3344']);

        // Water adjustment
        $this->postJson('/daily-planner/water', [
            'log_date' => '2026-11-18',
            'delta_ml' => 250,
        ])->assertStatus(200)->assertJsonPath('water_ml', 250);

        // Habit create + toggle
        $this->post('/daily-planner/habits', [
            'title' => 'Skincare',
            'icon' => '🧴',
        ])->assertRedirect();

        $habit = PlannerHabit::firstOrFail();
        $this->postJson("/daily-planner/habits/{$habit->id}/toggle", [
            'log_date' => '2026-11-18',
        ])->assertStatus(200)->assertJsonPath('completed', true);

        // Expense create
        $this->post('/daily-planner/expenses', [
            'entry_date' => '2026-11-18',
            'type' => 'expense',
            'amount' => 125.50,
            'category' => 'cafe',
            'title' => 'Matcha Latte',
        ])->assertRedirect();

        $this->assertDatabaseHas('partner_planner_expenses', [
            'profile_id' => $profile->id,
            'title' => 'Matcha Latte',
            'category' => 'cafe',
        ]);

        // Switch theme to lavender and verify PWA manifest reflects it
        $this->post('/daily-planner/settings', [
            'partner_name' => 'มายด์',
            'planner_title' => 'Mind Lavender Book',
            'theme_preset' => 'lavender',
            'water_goal_ml' => 2200,
            'cycle_length_days' => 28,
            'period_length_days' => 5,
        ])->assertRedirect();

        $this->get('/daily-planner/manifest.webmanifest')
            ->assertStatus(200)
            ->assertJsonPath('name', 'Mind Lavender Book')
            ->assertJsonPath('theme_color', '#7c3aed');

        $this->get('/daily-planner/sw.js')
            ->assertStatus(200);
    }
}
