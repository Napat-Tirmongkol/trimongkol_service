<?php

namespace App\Models\PartnerPlanner;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;

class PlannerProfile extends Model
{
    protected $table = 'partner_planner_profiles';

    protected $fillable = [
        'user_id',
        'partner_name',
        'planner_title',
        'theme_preset',
        'pin_hash',
        'magic_token_hash',
        'allowed_google_emails',
        'auth_version',
        'share_folk_shifts',
        'share_cycle_care_hint',
        'water_goal_ml',
        'monthly_budget_limit',
        'cycle_length_days',
        'period_length_days',
        'last_period_start',
    ];

    protected $hidden = [
        'pin_hash',
        'magic_token_hash',
    ];

    protected $casts = [
        'auth_version' => 'integer',
        'share_folk_shifts' => 'boolean',
        'share_cycle_care_hint' => 'boolean',
        'water_goal_ml' => 'integer',
        'monthly_budget_limit' => 'decimal:2',
        'cycle_length_days' => 'integer',
        'period_length_days' => 'integer',
        'last_period_start' => 'date',
    ];

    public const THEMES = [
        'blossom' => [
            'label' => 'Strawberry Milk',
            'emoji' => '🌸',
            'bg' => '#fff8fa',
            'surface' => '#ffffff',
            'surface_soft' => '#fdf2f7',
            'border' => '#f3d6e3',
            'accent' => '#db2777',
            'accent_hover' => '#be185d',
            'accent_soft' => '#fce7f3',
            'accent_text' => '#9d174d',
            'secondary_soft' => '#f3e8ff',
            'secondary_text' => '#6b21a8',
        ],
        'lavender' => [
            'label' => 'Lavender Cloud',
            'emoji' => '💜',
            'bg' => '#faf8ff',
            'surface' => '#ffffff',
            'surface_soft' => '#f5f2ff',
            'border' => '#e3daf8',
            'accent' => '#7c3aed',
            'accent_hover' => '#6d28d9',
            'accent_soft' => '#ede9fe',
            'accent_text' => '#5b21b6',
            'secondary_soft' => '#fce7f3',
            'secondary_text' => '#9d174d',
        ],
        'matcha' => [
            'label' => 'Matcha Oat',
            'emoji' => '🍵',
            'bg' => '#f6fbf9',
            'surface' => '#ffffff',
            'surface_soft' => '#eef8f4',
            'border' => '#cfe9df',
            'accent' => '#0f766e',
            'accent_hover' => '#115e59',
            'accent_soft' => '#ccfbf1',
            'accent_text' => '#115e59',
            'secondary_soft' => '#fef3c7',
            'secondary_text' => '#92400e',
        ],
        'peach' => [
            'label' => 'Peach Sorbet',
            'emoji' => '🍑',
            'bg' => '#fff9f5',
            'surface' => '#ffffff',
            'surface_soft' => '#fff2ea',
            'border' => '#f5d9c6',
            'accent' => '#c2410c',
            'accent_hover' => '#9a3412',
            'accent_soft' => '#ffedd5',
            'accent_text' => '#9a3412',
            'secondary_soft' => '#fce7f3',
            'secondary_text' => '#9d174d',
        ],
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PlannerItem::class, 'profile_id');
    }

    public function habits(): HasMany
    {
        return $this->hasMany(PlannerHabit::class, 'profile_id');
    }

    public function dailyLogs(): HasMany
    {
        return $this->hasMany(PlannerDailyLog::class, 'profile_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(PlannerExpense::class, 'profile_id');
    }

    public function themeTokens(): array
    {
        return self::THEMES[$this->theme_preset] ?? self::THEMES['blossom'];
    }

    public static function resolveOwnerUserId(): int
    {
        $allowed = (array) config('portfolio.allowed_emails', []);
        $primaryEmail = ! empty($allowed) ? strtolower((string) $allowed[0]) : null;
        if ($primaryEmail) {
            $owner = User::where('email', $primaryEmail)->first();
            if ($owner) {
                return (int) $owner->id;
            }
        }

        return (int) (auth()->id() ?? User::query()->value('id') ?? 1);
    }

    public static function resolveOrCreateForOwner(): self
    {
        $userId = self::resolveOwnerUserId();

        return self::firstOrCreate(
            ['user_id' => $userId],
            [
                'partner_name' => 'ที่รัก',
                'planner_title' => 'My Sweet Daily Planner',
                'theme_preset' => 'blossom',
                'auth_version' => 1,
                'share_folk_shifts' => true,
                'share_cycle_care_hint' => false,
                'water_goal_ml' => 2000,
                'cycle_length_days' => 28,
                'period_length_days' => 5,
            ]
        );
    }

    public function hasPinConfigured(): bool
    {
        $configPin = (string) (config('portfolio.partner_planner_pin') ?? '');

        return ! empty($this->pin_hash) || $configPin !== '';
    }

    public function verifyPin(string $pin): bool
    {
        $pin = trim($pin);
        if ($pin === '') {
            return false;
        }

        if (! empty($this->pin_hash) && Hash::check($pin, $this->pin_hash)) {
            return true;
        }

        $configPin = (string) (config('portfolio.partner_planner_pin') ?? '');
        if ($configPin !== '' && hash_equals($configPin, $pin)) {
            return true;
        }

        return false;
    }

    public function verifyMagicToken(string $token): bool
    {
        if (empty($this->magic_token_hash) || trim($token) === '') {
            return false;
        }

        return hash_equals($this->magic_token_hash, hash('sha256', trim($token)));
    }

    /** Parse configured Google emails into a lowercase list. */
    public function allowedGoogleEmailList(): array
    {
        $raw = (string) ($this->allowed_google_emails ?? '');
        $parts = preg_split('/[\s,;]+/', strtolower(trim($raw))) ?: [];

        return array_values(array_unique(array_filter($parts, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    public function isGoogleEmailAllowed(?string $email): bool
    {
        if (! $email) {
            return false;
        }

        return in_array(strtolower(trim($email)), $this->allowedGoogleEmailList(), true);
    }

    /** Sign a remember-device token bound to auth_version so PIN rotation revokes all devices. */
    public function makeDeviceToken(int $ttlDays = 90): string
    {
        $expires = Carbon::now()->addDays($ttlDays)->timestamp;
        $nonce = bin2hex(random_bytes(8));
        $payload = "{$this->id}|{$expires}|{$this->auth_version}|{$nonce}";
        $sig = hash_hmac('sha256', $payload, (string) config('app.key'));

        return base64_encode("{$payload}|{$sig}");
    }

    public function verifyDeviceToken(?string $cookie): bool
    {
        if (! $cookie) {
            return false;
        }

        $decoded = base64_decode($cookie, true);
        if ($decoded === false) {
            return false;
        }

        $parts = explode('|', $decoded);
        if (count($parts) !== 5) {
            return false;
        }

        [$profileId, $expires, $version, $nonce, $sig] = $parts;
        if ((int) $profileId !== (int) $this->id) {
            return false;
        }
        if ((int) $version !== (int) $this->auth_version) {
            return false;
        }
        if ((int) $expires < time()) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$profileId}|{$expires}|{$version}|{$nonce}", (string) config('app.key'));

        return hash_equals($expected, $sig);
    }

    /**
     * Predict next cycle window from the latest recorded period start or profile fallback.
     *
     * @return array<string, mixed>
     */
    public function cycleSummary(?Carbon $referenceDate = null): array
    {
        $tz = 'Asia/Bangkok';
        $today = ($referenceDate ?? Carbon::now($tz))->copy()->startOfDay();
        $cycleLen = max(20, min(45, (int) ($this->cycle_length_days ?: 28)));
        $periodLen = max(2, min(10, (int) ($this->period_length_days ?: 5)));

        $lastStart = $this->last_period_start
            ? Carbon::parse($this->last_period_start->toDateString(), $tz)->startOfDay()
            : null;

        if (! $lastStart) {
            return [
                'configured' => false,
                'cycle_length' => $cycleLen,
                'period_length' => $periodLen,
                'last_start' => null,
                'next_start' => null,
                'days_until' => null,
                'cycle_day' => null,
                'phase' => 'unknown',
                'phase_label' => 'ยังไม่ได้บันทึกวันแรกของรอบเดือน',
                'is_period_today' => false,
                'is_fertile_today' => false,
                'predicted_dates' => [],
                'fertile_dates' => [],
            ];
        }

        // Project forward cleanly if last recorded start is older than 1 cycle
        $projectedStart = $lastStart->copy();
        while ($projectedStart->copy()->addDays($cycleLen)->lte($today)) {
            $projectedStart->addDays($cycleLen);
        }

        $nextStart = $projectedStart->copy()->addDays($cycleLen);
        $cycleDay = (int) $projectedStart->diffInDays($today) + 1;
        $daysUntil = (int) $today->diffInDays($nextStart, false);

        $periodEnd = $projectedStart->copy()->addDays($periodLen - 1);
        $ovulationDay = max(10, $cycleLen - 14);
        $fertileStart = $projectedStart->copy()->addDays(max(0, $ovulationDay - 5));
        $fertileEnd = $projectedStart->copy()->addDays(max(0, $ovulationDay + 1));

        $isPeriodToday = $today->betweenIncluded($projectedStart, $periodEnd);
        $isFertileToday = $today->betweenIncluded($fertileStart, $fertileEnd);

        $phase = 'follicular';
        $phaseLabel = 'ช่วงหลังมีประจำเดือน — พลังงานกำลังฟื้นตัว ✨';
        if ($isPeriodToday) {
            $phase = 'period';
            $phaseLabel = 'ช่วงมีประจำเดือน — ดื่มน้ำอุ่น พักผ่อนเยอะๆ นะ 🌷';
        } elseif ($isFertileToday) {
            $phase = 'fertile';
            $phaseLabel = 'ช่วงไข่ตก — อารมณ์สดใส กระปรี้กระเปร่า 🌸';
        } elseif ($daysUntil <= 5) {
            $phase = 'pms';
            $phaseLabel = 'ใกล้รอบเดือนถัดไป — ถนอมใจตัวเอง กินของอร่อยเบาๆ 🧸';
        } elseif ($cycleDay > $periodLen) {
            $phase = 'luteal';
            $phaseLabel = 'ช่วงกลาง-ปลายรอบเดือน — ดูแลการนอนให้พอดี 🌙';
        }

        $predictedDates = [];
        for ($i = 0; $i < $periodLen; $i++) {
            $predictedDates[] = $nextStart->copy()->addDays($i)->toDateString();
        }
        $fertileDates = [];
        $cursor = $fertileStart->copy();
        while ($cursor->lte($fertileEnd)) {
            $fertileDates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return [
            'configured' => true,
            'cycle_length' => $cycleLen,
            'period_length' => $periodLen,
            'last_start' => $projectedStart->toDateString(),
            'next_start' => $nextStart->toDateString(),
            'days_until' => $daysUntil,
            'cycle_day' => $cycleDay,
            'phase' => $phase,
            'phase_label' => $phaseLabel,
            'is_period_today' => $isPeriodToday,
            'is_fertile_today' => $isFertileToday,
            'predicted_dates' => $predictedDates,
            'fertile_dates' => $fertileDates,
        ];
    }
}
