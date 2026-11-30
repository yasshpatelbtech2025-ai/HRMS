<?php

namespace App\Support;

use App\Models\DeviceRequest;
use App\Models\OfficeAttendance;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Office computers and office attendance. Every admin and user (not the director, not site
 * managers) signs in only from their own office computer:
 * - the first time, they set the computer they are on at Company › Office computer, and it locks;
 * - signing in on any other computer is refused and asks the director to approve that computer
 *   instead (Firm › Office attendance);
 * - their first sign-in of the day is the in time; the out time is the last sign-out or, when
 *   they never signed out, their last activity. Only the director sees it.
 *
 * The browser is known by a random key in a long-lived cookie; only its hash is stored.
 */
class OfficeComputer
{
    public const COOKIE = 'hrms_device';

    /** Whether this login is held to one office computer (and has its attendance kept). */
    public static function locks(?User $user): bool
    {
        return $user !== null && in_array($user->role, ['admin', 'user'], true);
    }

    private static function hash(?string $token): ?string
    {
        return $token ? hash('sha256', $token) : null;
    }

    /** This browser's key, made (and kept in the cookie) when it has none. */
    public static function key(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) !== 64) {
            $token = Str::random(64);
            Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 365 * 5, null, null, null, true, false, 'lax'));
            $request->cookies->set(self::COOKIE, $token);
        }

        return $token;
    }

    /** Whether the request comes from the user's own office computer. */
    public static function isTheirs(User $user, Request $request): bool
    {
        $hash = self::hash($request->cookie(self::COOKIE));

        return $hash !== null && $user->device !== null && hash_equals($user->device->token_hash, $hash);
    }

    /** "Chrome on Windows", from the browser's user agent. */
    public static function label(Request $request): string
    {
        $agent = (string) $request->userAgent();
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $system = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iPhone/iPad',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'unknown system',
        };

        return "{$browser} on {$system}";
    }

    /** First time: this browser becomes the user's office computer, locked at once. */
    public static function set(User $user, Request $request): UserDevice
    {
        $device = DB::transaction(function () use ($user, $request) {
            if ($device = UserDevice::where('user_id', $user->id)->lockForUpdate()->first()) {
                return $device; // already set: changing it needs the director
            }

            return UserDevice::create(['user_id' => $user->id, 'token_hash' => self::hash(self::key($request)), 'name' => self::label($request), 'last_used_at' => now()]);
        });
        $user->setRelation('device', $device);

        return $device;
    }

    /** A sign-in from another computer: ask the director to make it the office computer. */
    public static function ask(User $user, Request $request): DeviceRequest
    {
        $hash = self::hash(self::key($request));
        $pending = DeviceRequest::where('user_id', $user->id)->where('status', DeviceRequest::PENDING)->first();
        if ($pending && $pending->token_hash === $hash) {
            $pending->touch();

            return $pending;
        }
        // One request at a time: a newer computer replaces the older request.
        $pending?->update(['status' => 'replaced', 'decided_at' => now()]);

        $ask = DeviceRequest::create(['user_id' => $user->id, 'token_hash' => $hash, 'name' => self::label($request), 'ip' => $request->ip(), 'status' => DeviceRequest::PENDING]);
        \App\Support\Intimate::approvers(
            __('Office computer for approval: :name', ['name' => $user->name]),
            [__(':name signed in from a new computer (:device, IP :ip) and asked for it to be their office computer. It is waiting for the director\'s approval.', ['name' => $user->name, 'device' => $ask->name, 'ip' => $ask->ip])],
            route('firm.office-attendance'), __('Review the request'),
        );

        return $ask;
    }

    public static function approve(DeviceRequest $ask, User $director): void
    {
        DB::transaction(function () use ($ask, $director) {
            // The key may be someone else's computer: it can only belong to one login.
            UserDevice::where('token_hash', $ask->token_hash)->where('user_id', '!=', $ask->user_id)->delete();
            UserDevice::updateOrCreate(['user_id' => $ask->user_id], ['token_hash' => $ask->token_hash, 'name' => $ask->name, 'approved_by' => $director->id, 'last_used_at' => null]);
            $ask->update(['status' => 'approved', 'decided_by' => $director->id, 'decided_at' => now()]);
        });
    }

    public static function reject(DeviceRequest $ask, User $director): void
    {
        $ask->update(['status' => 'rejected', 'decided_by' => $director->id, 'decided_at' => now()]);
    }

    /** Signed in: the day's first sign-in is the in time. */
    public static function signedIn(User $user): void
    {
        self::day($user)->update(['last_seen_at' => now(), 'signed_out' => false]);
        UserDevice::where('user_id', $user->id)->update(['last_used_at' => now()]);
    }

    /** Still working: the last activity, at most once a minute. */
    public static function seen(User $user): void
    {
        if (Cache::add("office-seen:{$user->id}", 1, 60)) {
            self::day($user)->update(['last_seen_at' => now(), 'signed_out' => false]);
        }
    }

    /** Signed out: the out time (the last sign-out of the day counts). */
    public static function signedOut(User $user): void
    {
        self::day($user)->update(['last_seen_at' => now(), 'signed_out' => true]);
        Cache::forget("office-seen:{$user->id}");
    }

    /** Today's row, made with now as the in time. */
    private static function day(User $user): OfficeAttendance
    {
        $now = now();

        return OfficeAttendance::where('user_id', $user->id)->whereDate('date', $now)->first()
            ?? OfficeAttendance::create(['user_id' => $user->id, 'date' => $now->toDateString(), 'signed_in_at' => $now, 'last_seen_at' => $now]);
    }
}
