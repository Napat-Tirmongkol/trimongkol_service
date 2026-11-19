<?php

namespace App\Http\Controllers\PartnerPlanner;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePartnerPlannerAccess;
use App\Models\PartnerPlanner\PlannerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return view('partner-planner.login', [
                'tablesReady' => false,
                'profile' => null,
                'hasPin' => false,
                'hasGoogle' => false,
                'isOwnerSignedIn' => $this->isOwnerSignedIn($request),
            ]);
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();

        if ($this->alreadyAuthenticated($request, $profile)) {
            return redirect()->route('partner-planner.index');
        }

        return view('partner-planner.login', [
            'tablesReady' => true,
            'profile' => $profile,
            'hasPin' => $profile->hasPinConfigured(),
            'hasGoogle' => count($profile->allowedGoogleEmailList()) > 0 && ! empty(config('services.google.client_id')),
            'isOwnerSignedIn' => $this->isOwnerSignedIn($request),
        ]);
    }

    public function loginWithPin(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return back()->with('error', 'ระบบกำลังเตรียมฐานข้อมูล กรุณารอเจ้าของระบบกด Migrate');
        }

        $data = $request->validate([
            'pin' => ['required', 'string', 'min:4', 'max:16'],
        ]);

        $profile = PlannerProfile::resolveOrCreateForOwner();

        if (! $profile->hasPinConfigured()) {
            return back()->with('error', 'ยังไม่ได้ตั้งค่า PIN — ให้โฟล์คตั้ง PIN ที่หน้า /portfolio/partner-planner ก่อนนะ');
        }

        if (! $profile->verifyPin($data['pin'])) {
            return back()->with('error', 'รหัส PIN ไม่ถูกต้อง ลองใหม่อีกครั้งนะ 💕');
        }

        self::issuePartnerSession($request, $profile, 'pin', $request->boolean('remember', true));

        return redirect()->intended(route('partner-planner.index'))
            ->with('status', "ยินดีต้อนรับ {$profile->partner_name} 🌸");
    }

    public function loginWithMagic(Request $request, string $token): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return redirect()->route('partner-planner.login')
                ->with('error', 'ยังไม่ได้อัปเดตฐานข้อมูล Planner');
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();

        if (! $profile->verifyMagicToken($token)) {
            return redirect()->route('partner-planner.login')
                ->with('error', 'ลิงก์เข้าสู่ระบบหมดอายุหรือไม่ถูกต้อง กรุณาขอลิงก์ใหม่จากโฟล์คนะ');
        }

        self::issuePartnerSession($request, $profile, 'magic', true);

        return redirect()->route('partner-planner.index')
            ->with('status', "เปิด Planner ของ {$profile->partner_name} เรียบร้อย 💕");
    }

    public function redirectGoogle(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return redirect()->route('partner-planner.login');
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();
        if (count($profile->allowedGoogleEmailList()) === 0 || empty(config('services.google.client_id'))) {
            return redirect()->route('partner-planner.login')
                ->with('error', 'ยังไม่ได้เปิดใช้ Google Login สำหรับ Planner นี้');
        }

        $request->session()->put('google_login_intent', 'partner_planner');

        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    public function setupInitialPin(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles') || ! $this->isOwnerSignedIn($request)) {
            abort(403);
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();
        if ($profile->hasPinConfigured()) {
            return redirect()->route('partner-planner.login')
                ->with('error', 'PIN ถูกตั้งค่าไว้แล้ว');
        }

        $data = $request->validate([
            'pin' => ['required', 'string', 'min:4', 'max:16'],
            'partner_name' => ['nullable', 'string', 'max:80'],
        ]);

        $profile->pin_hash = Hash::make(trim($data['pin']));
        if (! empty($data['partner_name'])) {
            $profile->partner_name = trim($data['partner_name']);
        }
        $profile->save();

        self::issuePartnerSession($request, $profile, 'owner_setup', true);

        return redirect()->route('partner-planner.index')
            ->with('status', 'ตั้งรหัส PIN เริ่มต้นเรียบร้อยแล้ว! ส่งให้แฟนใช้งานได้เลย 💕');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget([
            'partner_planner_authenticated',
            'partner_planner_profile_id',
            'partner_planner_auth_version',
            'partner_planner_method',
            'partner_planner_email',
        ]);

        Cookie::queue(Cookie::forget(EnsurePartnerPlannerAccess::DEVICE_COOKIE));

        return redirect()->route('partner-planner.login')
            ->with('status', 'ล็อกหน้าจอ Planner เรียบร้อยแล้ว 🌙');
    }

    public static function issuePartnerSession(
        Request $request,
        PlannerProfile $profile,
        string $method,
        bool $remember = true,
        ?string $email = null
    ): void {
        $request->session()->regenerate();
        $request->session()->put([
            'partner_planner_authenticated' => true,
            'partner_planner_profile_id' => $profile->id,
            'partner_planner_auth_version' => $profile->auth_version,
            'partner_planner_method' => $method,
            'partner_planner_email' => $email,
        ]);

        if ($remember) {
            $token = $profile->makeDeviceToken(90);
            Cookie::queue(Cookie::make(
                EnsurePartnerPlannerAccess::DEVICE_COOKIE,
                $token,
                60 * 24 * 90,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'lax'
            ));
        }
    }

    private function alreadyAuthenticated(Request $request, PlannerProfile $profile): bool
    {
        if (
            (bool) $request->session()->get('partner_planner_authenticated')
            && (int) $request->session()->get('partner_planner_profile_id') === (int) $profile->id
            && (int) $request->session()->get('partner_planner_auth_version') === (int) $profile->auth_version
        ) {
            return true;
        }

        $cookie = $request->cookie(EnsurePartnerPlannerAccess::DEVICE_COOKIE);

        return $profile->verifyDeviceToken(is_string($cookie) ? $cookie : null);
    }

    private function isOwnerSignedIn(Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        $allowed = array_map('strtolower', (array) config('portfolio.allowed_emails', []));

        return in_array(strtolower((string) $user->email), $allowed, true);
    }
}
