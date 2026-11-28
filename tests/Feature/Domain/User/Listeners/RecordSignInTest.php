<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Contracts\Enums\IsSignInMethod;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\SignInResult;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Support\SignInMethods;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Enums\SsoSignInMethod;

test('a password sign-in records one sign-in entry with the password method', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'two_factor', 'user_id', 'impersonator_id'))->toBe([
        'event' => SignInEvent::SignIn,
        'result' => SignInResult::SignedIn,
        'method' => SignInMethod::Password,
        'two_factor' => false,
        'user_id' => $user->id,
        'impersonator_id' => null,
    ]);
});

test('the sign-in right after registration records one sign-in entry with the password method', function (): void {
    $this->enableFeature(Feature::Registration);

    $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'phone' => '+60123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = User::query()->where('email', 'test@example.com')->sole();
    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'two_factor', 'user_id'))->toBe([
        'event' => SignInEvent::SignIn,
        'result' => SignInResult::SignedIn,
        'method' => SignInMethod::Password,
        'two_factor' => false,
        'user_id' => $user->id,
    ]);
});

test('a right password records nothing while the two-factor challenge is pending', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    expect(SignInEntry::query()->count())->toBe(0);
});

test('a passed two-factor challenge records one sign-in entry with the password method and two-factor', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = User::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);

    $this->assertAuthenticatedAs($user);
    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'two_factor', 'user_id'))->toBe([
        'event' => SignInEvent::SignIn,
        'result' => SignInResult::SignedIn,
        'method' => SignInMethod::Password,
        'two_factor' => true,
        'user_id' => $user->id,
    ]);
});

test('a remember cookie from before the kit dropped remember me signs nobody in and records nothing', function (): void {
    $user = User::factory()->create();
    $recaller = auth()->guard('web')->getRecallerName();
    $passwordHash = auth()->guard('web')->hashPasswordForCookie($user->password);

    $this->withCookie($recaller, "{$user->id}|remember-token|{$passwordHash}")->get(route('settings'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect(SignInEntry::query()->count())->toBe(0);
});

test('a sign-in on a route with no sign-in method records an entry without a method', function (): void {
    $user = User::factory()->create();

    auth()->guard('web')->login($user);

    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'user_id'))->toBe([
        'event' => SignInEvent::SignIn,
        'result' => SignInResult::SignedIn,
        'method' => null,
        'user_id' => $user->id,
    ]);
});

test('a sign-in on another guard than the Fortify guard records nothing', function (): void {
    event(new Login('other', User::factory()->create(), false));

    expect(SignInEntry::query()->count())->toBe(0);
});

test('a sign-in records the method that the code named before it', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);
    $user = User::factory()->create();

    SignInMethods::signingInWith(SsoSignInMethod::Sso);
    auth()->guard('web')->login($user);

    expect(SignInEntry::query()->sole()->method)->toBe(SsoSignInMethod::Sso);
});

test('a sign-in on a route that a listed app enum knows records the method of that enum', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);
    $user = User::factory()->create();
    registerSignInRoute('sso.callback', $user);

    $this->get('/sign-in-route-test')->assertNoContent();

    expect(SignInEntry::query()->sole()->method)->toBe(SsoSignInMethod::Sso);
});

test('the method that the code named wins over the method of the route', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);
    $user = User::factory()->create();
    registerSignInRoute('sso.callback', $user, SignInMethod::Passkey);

    $this->get('/sign-in-route-test')->assertNoContent();

    expect(SignInEntry::query()->sole()->method)->toBe(SignInMethod::Passkey);
});

test('a sign-in with no named method on a route that no listed enum knows records no method', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);
    $user = User::factory()->create();
    registerSignInRoute('sso.start', $user);

    $this->get('/sign-in-route-test')->assertNoContent();

    expect(SignInEntry::query()->sole()->method)->toBeNull();
});

function registerSignInRoute(string $name, User $user, ?IsSignInMethod $named = null): void
{
    Route::middleware('web')->get('sign-in-route-test', function () use ($user, $named): Response {
        if ($named instanceof IsSignInMethod) {
            SignInMethods::signingInWith($named);
        }

        auth()->guard('web')->login($user);

        return response()->noContent();
    })->name($name);
}
