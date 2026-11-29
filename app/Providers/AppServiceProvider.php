<?php

namespace App\Providers;

use App\Models\Firm;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->useFirmMailAccount();

        // Live, every link the HRMS makes (password-reset emails, letters, redirects) uses its own address (APP_URL),
        // never the Host a request claims, so a request sent to the server directly cannot point a reset link elsewhere.
        if ($this->app->isProduction() && filled(config("app.url"))) {
            URL::forceRootUrl(config("app.url"));
            if (str_starts_with((string) config("app.url"), "https://")) {
                URL::forceScheme("https");
            }
        }

        // New and changed passwords: at least 10 characters with letters and numbers, and (live) not one
        // found in known data leaks (only the first 5 characters of its SHA-1 hash are sent to the check).
        Password::defaults(function () {
            $rule = Password::min(10)->letters()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // Compact page numbers everywhere (the "Showing x to y" text is in components/list-footer).
        Paginator::defaultView('components.ui.pagination');

        // N+1 guard: outside production a relation loaded lazily in a loop throws,
        // so missing eager loads show up in development and the tests.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Roles (config/access.php): admins manage users and companies and can delete; users cannot. An admin whose
        // page the director made read only does not get its Delete buttons either (the delete itself is refused anyway).
        Gate::define('admin', fn (User $user) => $user->isAdmin());
        Gate::define('delete-records', fn (User $user) => $user->isAdmin()
            && \App\Support\PageAccess::level($user, (string) request()->route()?->getName()) === \App\Support\PageAccess::WRITE);

        $this->defineRateLimits();

        // Sign-ins and sign-outs in the activity log.
        Event::listen(Login::class, fn (Login $e) => Activity::record('signed-in', userId: $e->user->getAuthIdentifier()));
        Event::listen(Logout::class, fn (Logout $e) => $e->user && Activity::record('signed-out', userId: $e->user->getAuthIdentifier()));
        // Office attendance (admins and users): the day's first sign-in is the in time, signing out the out time.
        // Only on their own office computer (or before it is set); being signed out for using another computer doesn't count.
        $atOffice = fn ($user) => \App\Support\OfficeComputer::locks($user) && (! $user->device || \App\Support\OfficeComputer::isTheirs($user, request()));
        Event::listen(Login::class, fn (Login $e) => $atOffice($e->user) && \App\Support\OfficeComputer::signedIn($e->user));
        Event::listen(Logout::class, fn (Logout $e) => $atOffice($e->user) && \App\Support\OfficeComputer::signedOut($e->user));
        Event::listen(Failed::class, fn (Failed $e) => Activity::record('sign-in-failed', description: (string) ($e->credentials['email'] ?? ''), userId: $e->user?->getAuthIdentifier()));
        Event::listen(Lockout::class, fn (Lockout $e) => Activity::record('locked-out', description: (string) $e->request->input('email')));
    }

    /**
     * Request limits (429 "Too many requests" beyond them). Sign-in also
     * locks one email after 5 wrong passwords (LoginRequest).
     */
    private function defineRateLimits(): void
    {
        // Many emails tried from one address (credential stuffing).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('login|'.$request->ip()));
        // Forgot / reset / confirm / change password.
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(6)->by('password|'.$request->ip()));

        // Signed-in use, per account: generous for browsing, tighter for saves,
        // tightest for exports and PDFs (the heaviest requests).
        RateLimiter::for('app', function (Request $request) {
            $key = $request->user()?->id ?? $request->ip();

            if (Str::is(['*export*', '*pdf*', '*payslip*', '*template*', '*download*'], (string) $request->route()?->getName())) {
                return Limit::perMinute(30)->by("exports|{$key}");
            }

            return $request->isMethodSafe()
                ? Limit::perMinute(300)->by("reads|{$key}")
                : Limit::perMinute(60)->by("writes|{$key}");
        });
    }

    /**
     * Send email through the SMTP account set in Company › Firm › Mail setup,
     * when there is one (cached encrypted - it holds the SMTP password;
     * cleared when the firm is saved). New joiner and payslip mail each get a
     * mailer of their own (FirmMail), from their own account when one is set.
     */
    private function useFirmMailAccount(): void
    {
        if ($this->app->runningUnitTests()) {
            return;
        }

        try {
            $mail = Cache::rememberForever('firm-mail', function () {
                $firm = Firm::query()->first();
                $smtp = $firm?->mailConfig();

                if (! $smtp) {
                    return false;
                }
                $purposes = collect(Firm::MAIL_PURPOSES)->keys()->mapWithKeys(fn ($purpose) => [$purpose => $firm->mailConfig($purpose)
                    + ['from' => ['address' => $firm->mailConfig($purpose)['username'], 'name' => $firm->establishment_name]]]);

                return Crypt::encrypt(['smtp' => $smtp, 'from' => ['address' => $firm->mail_username, 'name' => $firm->establishment_name], 'purposes' => $purposes->all()]);
            });
            $mail = $mail ? Crypt::decrypt($mail) : null;
        } catch (Throwable) {
            return; // e.g. before the firms table exists
        }

        if ($mail) {
            config(['mail.default' => 'smtp', 'mail.mailers.smtp' => $mail['smtp'], 'mail.from' => $mail['from']]);
            foreach ($mail['purposes'] ?? [] as $purpose => $mailer) {
                config(["mail.mailers.{$purpose}" => $mailer]);
            }
        }
    }
}
