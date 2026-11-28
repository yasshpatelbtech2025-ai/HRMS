<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        // A mail setup that cannot send (Company › Firm › Mail setup) says so instead of a server error.
        try {
            $status = Password::sendResetLink(
                $request->only('email')
            );
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface $e) {
            report($e);

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => __('The reset email could not be sent: the HRMS mail account is not working. Ask an admin to check Company › Firm › Mail setup.')]);
        }

        // One answer whether or not the email has a login (or asked a moment ago), so this page cannot be
        // used to find out who has an HRMS login.
        return back()->with('status', __('If that email has an HRMS login, a link to reset its password has been sent to it. If nothing arrives in a few minutes, ask an admin.'));
    }
}
