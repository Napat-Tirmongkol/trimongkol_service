<?php

namespace App\Http\Middleware;

use App\Models\PartnerPlanner\PlannerProfile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Isolates /daily-planner from /portfolio/* so the partner has her own private
 * daily workspace via PIN, Magic Link, Remember-Device cookie, or allowed Google email
 * without granting access to Folk's financial portfolio.
 */
class EnsurePartnerPlannerAccess
{
    public const DEVICE_COOKIE = 'partner_planner_device';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Schema::hasTable('partner_planner_profiles')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Planner tables not migrated yet.'], 503);
            }

            return redirect()->route('partner-planner.login');
        }

        $profile = PlannerProfile::resolveOrCreateForOwner();

        if ($this->isSessionValid($request, $profile) || $this->tryRestoreFromCookie($request, $profile)) {
            $request->attributes->set('partner_planner_profile', $profile);

            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return redirect()->guest(route('partner-planner.login'));
    }

    private function isSessionValid(Request $request, PlannerProfile $profile): bool
    {
        return (bool) $request->session()->get('partner_planner_authenticated')
            && (int) $request->session()->get('partner_planner_profile_id') === (int) $profile->id
            && (int) $request->session()->get('partner_planner_auth_version') === (int) $profile->auth_version;
    }

    private function tryRestoreFromCookie(Request $request, PlannerProfile $profile): bool
    {
        $cookie = $request->cookie(self::DEVICE_COOKIE);
        if (! $profile->verifyDeviceToken(is_string($cookie) ? $cookie : null)) {
            return false;
        }

        $request->session()->put([
            'partner_planner_authenticated' => true,
            'partner_planner_profile_id' => $profile->id,
            'partner_planner_auth_version' => $profile->auth_version,
            'partner_planner_method' => 'device',
        ]);

        return true;
    }
}
