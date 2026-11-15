<?php

namespace App\Http\Controllers;

use App\Models\DeviceRequest;
use App\Support\OfficeComputer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Company › Office computer (admins and users, not the director): set the computer you are on
 * as your office computer, once. After that you sign in only from it; another computer needs
 * the director's approval (asked when you sign in there).
 */
class OfficeComputerController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('companies.office-computer', [
            'device' => $user->device,
            'thisOne' => $user->device && OfficeComputer::isTheirs($user, $request),
            'label' => OfficeComputer::label($request),
            'pending' => DeviceRequest::where('user_id', $user->id)->where('status', DeviceRequest::PENDING)->latest()->first(),
            'last' => DeviceRequest::where('user_id', $user->id)->whereIn('status', ['approved', 'rejected'])->latest('decided_at')->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->device !== null, 403, __('Your office computer is already set. Ask the director to approve a change.'));
        OfficeComputer::set($user, $request);

        return redirect()->route('company.office-computer')->with('status', __('This computer is now your office computer. You can sign in only from here.'));
    }
}
