<?php

namespace App\Http\Controllers\Portfolio;

use App\Http\Controllers\Controller;
use App\Models\PartnerPlanner\PlannerItem;
use App\Models\PartnerPlanner\PlannerProfile;
use App\Services\PartnerPlanner\CoupleScheduleMatcher;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PartnerPlannerController extends Controller
{
    public function index(CoupleScheduleMatcher $matcher): View
    {
        $tablesReady = Schema::hasTable('partner_planner_profiles');
        if (! $tablesReady) {
            return view('portfolio.partner-planner', [
                'tablesReady' => false,
                'profile' => null,
                'sharedItems' => collect(),
                'coupleMatch' => null,
                'cycleHint' => null,
            ]);
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();
        $tz = 'Asia/Bangkok';
        $today = Carbon::now($tz)->startOfDay();

        $sharedItems = PlannerItem::query()
            ->where('profile_id', $profile->id)
            ->where('share_with_folk', true)
            ->whereDate('plan_date', '>=', $today->toDateString())
            ->whereDate('plan_date', '<=', $today->copy()->addDays(14)->toDateString())
            ->orderBy('plan_date')
            ->orderBy('start_time')
            ->get();

        $coupleMatch = $matcher->buildMatchWindow($profile, $today, 7);

        $cycleHint = null;
        if ($profile->share_cycle_care_hint) {
            $summary = $profile->cycleSummary($today);
            if ($summary['configured'] && in_array($summary['phase'], ['period', 'pms'], true)) {
                $cycleHint = $summary['phase'] === 'period'
                    ? 'แฟนอยู่ในช่วงมีประจำเดือน — พาไปกินของอุ่นๆ / เตรียมน้ำอุ่นหรือของหวานปลอบใจหน่อยนะ 💕'
                    : 'ใกล้ช่วงรอบเดือนของแฟนแล้ว (อีก ' . $summary['days_until'] . ' วัน) — ดูแลใจดีๆ เป็นพิเศษเลย 🌸';
            }
        }

        return view('portfolio.partner-planner', compact(
            'tablesReady',
            'profile',
            'sharedItems',
            'coupleMatch',
            'cycleHint'
        ));
    }

    public function updateConfig(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return back()->with('error', 'กรุณารัน migration ก่อนตั้งค่า');
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();

        $data = $request->validate([
            'partner_name' => ['required', 'string', 'max:80'],
            'planner_title' => ['required', 'string', 'max:120'],
            'theme_preset' => ['required', 'in:blossom,lavender,matcha,peach'],
            'allowed_google_emails' => ['nullable', 'string', 'max:500'],
            'pin' => ['nullable', 'string', 'min:4', 'max:16'],
        ]);

        $profile->partner_name = trim($data['partner_name']);
        $profile->planner_title = trim($data['planner_title']);
        $profile->theme_preset = $data['theme_preset'];
        $profile->allowed_google_emails = $data['allowed_google_emails'] ? trim($data['allowed_google_emails']) : null;
        $profile->share_folk_shifts = $request->boolean('share_folk_shifts');

        if (! empty($data['pin'])) {
            $profile->pin_hash = Hash::make(trim($data['pin']));
            $profile->auth_version = (int) $profile->auth_version + 1;
        }

        $profile->save();

        return redirect()->route('portfolio.partner-planner.index')
            ->with('status', 'บันทึกการตั้งค่า Partner Planner เรียบร้อย 💕');
    }

    public function generateMagicLink(): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return back()->with('error', 'กรุณารัน migration ก่อน');
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();
        $rawToken = Str::random(40);
        $profile->magic_token_hash = hash('sha256', $rawToken);
        $profile->save();

        $url = route('partner-planner.magic', ['token' => $rawToken]);

        return redirect()->route('portfolio.partner-planner.index')
            ->with('magic_link_url', $url)
            ->with('status', 'สร้างลิงก์เข้าแอปส่วนตัวให้แฟนเรียบร้อย! กดคัดลอกส่งให้แฟนได้เลย 🔗');
    }

    public function revokeDevices(): RedirectResponse
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            return back();
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();
        $profile->auth_version = (int) $profile->auth_version + 1;
        $profile->magic_token_hash = null;
        $profile->save();

        return redirect()->route('portfolio.partner-planner.index')
            ->with('status', 'ยกเลิกการจำเครื่องและ Magic Link ทั้งหมดแล้ว 🔒');
    }
}
