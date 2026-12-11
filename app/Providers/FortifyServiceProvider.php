<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use App\Support\Countries;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        VerifyEmail::createUrlUsing(fn (object $notifiable): string => URL::temporarySignedRoute(
            'verification.confirm',
            now()->addMinutes(config('auth.verification.expire', 60)),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())],
        ));

        Fortify::loginView(function (Request $request) {
            $this->rememberReturnUrl($request);

            return view('auth.login');
        });
        Fortify::registerView(fn () => view('auth.register', ['countries' => Countries::options()]));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));

        // Pending users may log in (to see their status); rejected and banned users may not.
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::where('email', Str::lower(trim((string) $request->input('email'))))->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if (! $user->status->canLogin()) {
                throw ValidationException::withMessages([
                    Fortify::username() => $user->status->loginBlockedMessage(),
                ]);
            }

            return $user;
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }

    /**
     * Sends the player back to the page they clicked "Log in" on, instead of the default landing page.
     * Left alone when the previous page is not a plain page of ours (home, auth or admin pages, other sites).
     */
    private function rememberReturnUrl(Request $request): void
    {
        $previous = url()->previous(false);
        $path = '/'.ltrim((string) parse_url($previous, PHP_URL_PATH), '/');

        $isOurPage = parse_url($previous, PHP_URL_HOST) === $request->getHost();
        $isAuthPage = preg_match('#^/(login|register|forgot-password|reset-password|email|two-factor|user|logout|admin)#', $path) === 1;

        if ($isOurPage && ! $isAuthPage && $path !== '/') {
            $request->session()->put('url.intended', $previous);
        }
    }
}
