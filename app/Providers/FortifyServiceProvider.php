<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\User\Actions\Registration\RegisterUser;
use App\Domain\User\Actions\Security\ResetForgottenPassword;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\User;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Domain\User\Support\SignInRefusal;
use App\Domain\User\Support\SignInThrottle;
use App\Domain\User\Support\VerifyPasskey;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasskeyConfirmationResponse;
use App\Http\Responses\PasskeyLoginResponse;
use App\Http\Responses\PasswordConfirmedResponse;
use App\Http\Responses\RedirectAsIntended;
use App\Http\Responses\RegisterResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Http\Responses\VerifyEmailResponse;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Hashing\HashManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\RedirectAsIntended as BaseRedirectAsIntended;
use Laravel\Passkeys\Actions\VerifyPasskey as BaseVerifyPasskey;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse as PasskeyConfirmationResponseContract;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Laravel\Passkeys\Passkeys;
use SensitiveParameter;

class FortifyServiceProvider extends ServiceProvider
{
    private const array OWN_SIGN_IN_METHOD_ROUTES = [
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'passkey.registration-options',
        'passkey.store',
        'passkey.destroy',
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->singleton(PasskeyConfirmationResponseContract::class, PasskeyConfirmationResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
        $this->app->singleton(VerifyEmailResponseContract::class, VerifyEmailResponse::class);
        $this->app->singleton(PasswordConfirmedResponseContract::class, PasswordConfirmedResponse::class);
        $this->app->bind(BaseRedirectAsIntended::class, RedirectAsIntended::class);
        $this->app->bind(BaseVerifyPasskey::class, VerifyPasskey::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureUserProviders();
        $this->configureViews();
        $this->configureRateLimiting();
        self::requireVerificationForOwnSignInMethods();
    }

    public static function requireVerificationForOwnSignInMethods(): void
    {
        $verification = ['verified', 'phone.verified'];

        // getByName() cannot find these routes until the app has booted. middleware() only appends.
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array($route->getName(), self::OWN_SIGN_IN_METHOD_ROUTES, true)) {
                continue;
            }

            $middleware = collect($route->middleware())->diff($verification);

            $route->action['middleware'] = $middleware->takeUntil('password.confirm')
                ->merge($verification)
                ->merge($middleware->skipUntil('password.confirm'))
                ->all();
        }
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetForgottenPassword::class);
        Fortify::createUsersUsing(RegisterUser::class);
        Fortify::confirmPasswordsUsing(function (User $user, #[SensitiveParameter] ?string $password): bool {
            if (Impersonation::active()) {
                $user = Impersonation::impersonator();
            }

            if (! $user instanceof User || ! Hash::check((string) $password, $user->password)) {
                return false;
            }

            IdentityConfirmation::record(ConfirmationMethod::Password);

            return true;
        });
        Passkeys::authorizeLoginUsing(function (Request $request, mixed $user): bool {
            if ($user instanceof User && $user->status === UserStatus::Deactivated) {
                SignInRefusal::notActive($user, SignInMethod::Passkey);
            }

            return true;
        });
    }

    /**
     * Configure the user provider of the password resets.
     */
    private function configureUserProviders(): void
    {
        auth()->provider('active-users', function (Application $app, array $config): EloquentUserProvider {
            $model = $config['model'] ?? null;

            throw_unless(is_string($model), InvalidArgumentException::class, 'The active-users user provider needs a model.');

            return new EloquentUserProvider($app->make(HashManager::class), $model)
                ->withQuery(fn (Builder $query) => $query->whereNull('deactivated_at'));
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (): Factory|View => view('livewire.auth.login'));
        Fortify::verifyEmailView(fn (): Factory|View => view('livewire.auth.verify-email'));
        Fortify::twoFactorChallengeView(fn (): Factory|View => view('livewire.auth.two-factor-challenge'));
        Fortify::confirmPasswordView(function (): Factory|View {
            $value = request()->query('method');
            $only = is_string($value) ? ConfirmationMethods::tryFind($value) : null;

            return view('livewire.auth.confirm-identity', ['methods' => ConfirmationMethods::available($only)]);
        });
        Fortify::registerView(fn (): Factory|View => view('livewire.auth.register'));
        Fortify::resetPasswordView(fn (): Factory|View => view('livewire.auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn (): Factory|View => view('livewire.auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by($request->session()->get('login.id'))
            ->response(fn (Request $request, array $headers): never => SignInThrottle::twoFactor($headers)));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = $request->string(Fortify::username())
                ->lower()
                ->append('|'.$request->ip())
                ->transliterate()
                ->value();

            return Limit::perMinute(5)
                ->by($throttleKey)
                ->response(fn (Request $request, array $headers): never => SignInThrottle::login($throttleKey, $headers));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->string('credential.id')->value();
            $throttleKey = ($credentialId ?: $request->session()->getId()).'|'.$request->ip();

            return Limit::perMinute(10)
                ->by($throttleKey)
                ->response(fn (Request $request, array $headers): never => SignInThrottle::passkeys($throttleKey, $headers));
        });

        RateLimiter::for('guest-forms', function (Request $request): Limit {
            if (! $request->routeIs('register.store', 'password.email')) {
                return Limit::none();
            }

            return Limit::perMinute(5)->by($request->route()?->getName().'|'.$request->ip());
        });
    }
}
