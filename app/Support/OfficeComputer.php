<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Attendance\PunchProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Office staff (users linked to an employee of the firm's office company) sign in only from
 * a registered office computer, unless they are admins. On that computer the day's first
 * sign-in records their punch in and each sign-out a punch out (Attendance, source "office").
 *
 * A computer is registered by an admin from Company › Firm › Office attendance: the browser
 * gets a long random key in a cookie, and only its hash is stored.
 */
class OfficeComputer
{
    public const COOKIE = 'office_pc';

    /** Whether this user may only sign in from an office computer. */
    public static function locks(?User $user): bool
    {
        return $user !== null && $user->employee_id !== null && ! $user->isAdmin();
    }

    /** The office computer this request comes from, if any. */
    public static function current(Request $request): ?object
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) < 40) {
            return null;
        }

        return DB::table('office_computers')->where('token_hash', hash('sha256', $token))->first();
    }

    /** Registers this browser as an office computer (sets the cookie on the response). */
    public static function register(string $name, User $by): void
    {
        $token = Str::random(64);
        DB::table('office_computers')->insert(['name' => $name, 'token_hash' => hash('sha256', $token), 'registered_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
        // Five years; HTTP only, so page scripts cannot read it.
        Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 365 * 5, null, null, null, true, false, 'lax'));
    }

    /** The day's first sign-in on an office computer: the punch in. */
    public static function punchIn(User $user, Request $request): void
    {
        $computer = self::current($request);
        $employee = $user->employee;
        if (! $computer || ! $employee) {
            return;
        }
        $now = CarbonImmutable::now()->startOfMinute();
        DB::table('office_computers')->where('id', $computer->id)->update(['last_used_at' => now()]);
        if (Attendance::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('work_date', $now)->where('type', Attendance::IN)->exists()) {
            return; // signed in again later in the day: still the first time counts
        }
        self::punch($employee, Attendance::IN, $now, $computer->name);
    }

    /** Signing out on an office computer: the punch out (the day's last one counts). */
    public static function punchOut(User $user, Request $request): void
    {
        $computer = self::current($request);
        $employee = $user->employee;
        if (! $computer || ! $employee) {
            return;
        }
        $now = CarbonImmutable::now()->startOfMinute();
        // Only one out per day: a later sign-out replaces the earlier one.
        CompanyAccess::asSystem(fn () => Attendance::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('work_date', $now)
            ->where('type', Attendance::OUT)->where('source', 'office')->where('is_locked', false)->delete());
        self::punch($employee, Attendance::OUT, $now, $computer->name);
    }

    /** Recorded by the app itself: the staff member need not have access to the office company. */
    private static function punch($employee, string $type, CarbonImmutable $time, string $device): void
    {
        CompanyAccess::asSystem(function () use ($employee, $type, $time, $device) {
            $employee->attendances()->create([
                'company_id' => $employee->company_id, 'punched_at' => $time, 'work_date' => $time->toDateString(),
                'type' => $type, 'source' => 'office', 'device' => $device, 'shift_id' => $employee->shift_id,
            ]);
            app(PunchProcessor::class)->process($employee, $time, $time);
        });
    }
}
