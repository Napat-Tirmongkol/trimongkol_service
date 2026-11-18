<?php

namespace App\Http\Controllers\Portfolio;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PartnerPlanner\AuthController as PartnerPlannerAuthController;
use App\Models\PartnerPlanner\PlannerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Google OAuth sign-in for the personal portfolio. Three steps:
 *  - `showLogin` renders the marketing-ish entry page (one big button).
 *  - `redirect`  bounces to Google's consent screen via Socialite.
 *  - `callback`  trades the code for the user, enforces the allowlist,
 *    finds-or-creates the matching `users` row, signs them in.
 *
 * The allowlist enforcement here is belt-and-braces: even if Google returns
 * a different account, `EnsurePortfolioAccess` middleware will still slam
 * the door — but rejecting in the callback gives a friendlier error.
 */
class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check() && $this->emailAllowed(Auth::user()->email)) {
            return redirect()->route('portfolio.dashboard');
        }

        return view('portfolio.login');
    }

    public function redirect()
    {
        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    public function callback(Request $request)
    {
        $intent = $request->session()->pull('google_login_intent');

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            if ($intent === 'partner_planner') {
                return redirect()->route('partner-planner.login')
                    ->with('error', 'การเข้าสู่ระบบด้วย Google ไม่สำเร็จ ลองใหม่อีกครั้งนะ');
            }

            return redirect()->route('portfolio.login')
                ->with('error', __('app.portfolio.login.error_oauth'));
        }

        $email = strtolower((string) $googleUser->getEmail());

        if ($intent === 'partner_planner' && Schema::hasTable('partner_planner_profiles')) {
            $profile = PlannerProfile::resolveOrCreateForOwner();
            if (! $email || (! $profile->isGoogleEmailAllowed($email) && ! $this->emailAllowed($email))) {
                return redirect()->route('partner-planner.login')
                    ->with('error', 'อีเมล Google นี้ยังไม่ได้รับอนุญาตให้เข้า Planner');
            }

            PartnerPlannerAuthController::issuePartnerSession($request, $profile, 'google', true, $email);

            return redirect()->route('partner-planner.index')
                ->with('status', "ยินดีต้อนรับ {$profile->partner_name} 🌸");
        }

        if (! $email || ! $this->emailAllowed($email)) {
            return redirect()->route('portfolio.login')
                ->with('error', __('app.portfolio.login.error_not_allowed'));
        }

        $user = User::query()
            ->where('google_id', $googleUser->getId())
            ->orWhere('email', $email)
            ->first();

        $isNew = false;
        if (! $user) {
            $isNew = true;
            $user = new User();
            $user->name = $googleUser->getName() ?: $email;
            $user->email = $email;
            $user->password = bcrypt(Str::random(40)); // never used; we sign in via OAuth
            $user->email_verified_at = now();
        }

        $user->google_id = $googleUser->getId();
        $user->avatar_url = $googleUser->getAvatar();
        $user->last_login_at = now();
        $user->save();

        if ($isNew) {
            event(new \Illuminate\Auth\Events\Registered($user));
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('portfolio.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portfolio.login');
    }

    private function emailAllowed(?string $email): bool
    {
        if (! $email) {
            return false;
        }

        $allowed = array_map('strtolower', (array) config('portfolio.allowed_emails', []));

        return in_array(strtolower($email), $allowed, true);
    }
}
