<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A changed or reset password signs the account out everywhere else (other browsers, "remember me" cookies),
        // so a stolen session does not outlive the password it was opened with.
        $middleware->appendToGroup('web', \Illuminate\Session\Middleware\AuthenticateSession::class);
        // Roles: admin-only pages, no deletes for users, deactivated accounts signed out.
        $middleware->appendToGroup('web', \App\Http\Middleware\EnforceRoleAccess::class);
        // The top-bar company carries across pages (?company=).
        $middleware->appendToGroup('web', \App\Http\Middleware\UseCurrentCompany::class);
        // Admins set up two-step sign-in before anything else.
        $middleware->appendToGroup('web', \App\Http\Middleware\RequireTwoFactor::class);
        // Office staff only from a registered office computer.
        $middleware->appendToGroup('web', \App\Http\Middleware\OfficeComputerOnly::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // The site attendance app signs in on its own page, never the HRMS login.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('site', 'site/*') ? route('site.login') : route('login'));

        // Published through a Cloudflare Tunnel: cloudflared on this server forwards to
        // localhost, so trust X-Forwarded-* (notably Proto=https) only from loopback.
        // Fixed here because .env isn't loaded yet when this runs (nor with config:cache).
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Each error in the log carries the reference shown on its error page.
        $exceptions->context(fn () => ['ref' => \App\Support\ErrorExplanation::reference()]);

        // An unexpected error: the page says what went wrong and why (App\Support\ErrorExplanation),
        // with the technical message for admins and the director. Expected ones (not found, no
        // access, a form to correct…) keep their own pages.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (config('app.debug') || $request->expectsJson()
                || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $e instanceof \Illuminate\Validation\ValidationException
                || $e instanceof \Illuminate\Auth\AuthenticationException
                || $e instanceof \Illuminate\Auth\Access\AuthorizationException
                || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $e instanceof \Illuminate\Session\TokenMismatchException
                || $e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                return null;
            }
            try {
                $user = $request->user();
                $showTechnical = $user && (in_array($user->role, ['admin', 'director'], true));
            } catch (Throwable) {
                $showTechnical = false; // the database itself may be what failed
            }

            return response()->view('errors.500', ['explain' => \App\Support\ErrorExplanation::for($e), 'showTechnical' => $showTechnical], 500);
        });
    })->create();
