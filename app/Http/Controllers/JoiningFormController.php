<?php

namespace App\Http\Controllers;

use App\Actions\SaveEmployee;
use App\Http\Requests\JoiningFormRequest;
use App\Models\Employee;
use App\Models\JoiningForm;
use App\Models\JoiningLink;
use App\Models\User;
use App\Notifications\NewJoinerSubmitted;
use App\Support\PfNomination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * The public joining form a new employee fills in from the link HR sends
 * them (Employee › New joiners). No sign-in; the link's token is the key.
 */
class JoiningFormController extends Controller
{
    public function create(string $token): View
    {
        abort_unless(JoiningLink::isValid($token), 404);

        return view('joining.form', [
            'token' => $token,
            'public' => true,
            'employee' => new Employee(['country' => 'India']),
            'companies' => collect(), 'departments' => collect(), 'subDepartments' => collect(), 'positions' => collect(),
            'shifts' => collect(), 'officers' => collect(),
            // Only fixed suggestions: other employees' places are not shown to the public.
            'cities' => collect(), 'talukas' => collect(), 'districts' => collect(),
            'states' => collect(CompanyController::STATES)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'countries' => collect(config('employee.countries')),
        ]);
    }

    public function store(JoiningFormRequest $request, string $token): RedirectResponse
    {
        $details = $request->details();

        $form = JoiningForm::create([
            'first_name' => $details['first_name'], 'last_name' => $details['last_name'],
            'email' => $details['email'], 'phone' => $details['phone'], 'data' => $details,
        ]);

        $form->update(['files' => collect($request->uploads())
            ->map(fn ($file, string $field) => SaveEmployee::storeFile($form->directory(), $field, $file))
            ->all()]);

        Notification::send(User::where('is_active', true)->where('is_demo', false)->get(), new NewJoinerSubmitted($form));

        // This browser may print the PF nomination it just sent (and nobody else's).
        $request->session()->put('joining.sent', $form->uuid);

        return redirect()->route('joining.done', $token);
    }

    public function done(string $token): View
    {
        abort_unless(JoiningLink::isValid($token), 404);

        return view('joining.done', ['token' => $token, 'sent' => (bool) $this->sentForm()]);
    }

    /** The PF nomination (Form 2) the joiner just sent, filled in, to print and sign. */
    public function pfNomination(string $token): View
    {
        abort_unless(JoiningLink::isValid($token), 404);
        $form = $this->sentForm() ?? abort(404);

        return view('employees.pf-nomination', ['employee' => PfNomination::fromJoining($form), 'establishment' => '']);
    }

    private function sentForm(): ?JoiningForm
    {
        $uuid = session('joining.sent');

        return $uuid ? JoiningForm::pending()->where('uuid', $uuid)->first() : null;
    }
}
