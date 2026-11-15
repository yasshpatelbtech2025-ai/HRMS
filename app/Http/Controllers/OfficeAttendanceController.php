<?php

namespace App\Http\Controllers;

use App\Models\DeviceRequest;
use App\Models\OfficeAttendance;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\OfficeComputer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Firm › Office attendance (the director only): every admin's and user's sign-in and sign-out
 * times by day, the requests to change an office computer, and each login's office computer.
 */
class OfficeAttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')), null, false) ?? CarbonImmutable::today()->startOfMonth();
        $people = User::whereIn('role', ['admin', 'user'])->with('device')
            ->orderByRaw("case role when 'admin' then 0 else 1 end")->orderBy('name')->get();
        $days = OfficeAttendance::whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()])->get()
            ->groupBy(fn ($d) => $d->date->format('Y-m-d'))->map(fn ($rows) => $rows->keyBy('user_id'));
        // People who have left still show if they have days this month.
        $people = $people->filter(fn (User $u) => $u->is_active || $days->contains(fn ($rows) => $rows->has($u->id)))->values();

        return view('companies.office-attendance', [
            'month' => $month,
            'people' => $people,
            'days' => $days,
            'requests' => DeviceRequest::with('user.device')->where('status', DeviceRequest::PENDING)->latest()->get(),
        ]);
    }

    public function approve(Request $request, DeviceRequest $deviceRequest): RedirectResponse
    {
        abort_unless($deviceRequest->status === DeviceRequest::PENDING, 404);
        OfficeComputer::approve($deviceRequest, $request->user());

        return back()->with('status', __(':name can now sign in from the new computer (:device).', ['name' => $deviceRequest->user->name, 'device' => $deviceRequest->name]));
    }

    public function reject(Request $request, DeviceRequest $deviceRequest): RedirectResponse
    {
        abort_unless($deviceRequest->status === DeviceRequest::PENDING, 404);
        OfficeComputer::reject($deviceRequest, $request->user());

        return back()->with('status', __('Request from :name refused; they keep their office computer.', ['name' => $deviceRequest->user->name]));
    }

    /** Clear a login's office computer: they set it again (from wherever they next sign in). */
    public function reset(User $user): RedirectResponse
    {
        UserDevice::where('user_id', $user->id)->delete();

        return back()->with('status', __(':name\'s office computer is cleared; they set it again when they next sign in.', ['name' => $user->name]));
    }
}
