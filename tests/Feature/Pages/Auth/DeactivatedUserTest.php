<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Actions\Management\ActivateUser;
use App\Domain\User\Actions\Management\DeactivateUser;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\SignInResult;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

function signInWithPassword(User $user): void
{
    auth()->forgetGuards();
    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
}

function deactivateByStaff(User $user): void
{
    DeactivateUser::make()->execute(User::factory()->create(), $user, 'Left the organization.');
}

function activateByStaff(User $user): void
{
    ActivateUser::make()->execute(User::factory()->create(), $user);
}

test('a deactivated user with the right password is refused as not active and gets one failed sign-in entry', function (): void {
    $user = User::factory()->deactivated()->create();

    $response = $this->from(route('login'))->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('auth.not_active')]);
    $this->assertGuest();
    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'two_factor', 'user_id'))->toBe([
        'event' => SignInEvent::FailedSignIn,
        'result' => SignInResult::AccountNotActive,
        'method' => SignInMethod::Password,
        'two_factor' => false,
        'user_id' => $user->id,
    ]);
});

test('a deactivated user with a wrong password gets the wrong password message', function (): void {
    $user = User::factory()->deactivated()->create();

    $response = $this->from(route('login'))->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    $response->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
    expect(SignInEntry::query()->sole()->result)->toBe(SignInResult::WrongPassword);
});

test('a deactivated user with two-factor authentication is refused after the password, before the code page', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = User::factory()->withTwoFactor()->deactivated()->create();

    $response = $this->from(route('login'))->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.not_active')])
        ->assertSessionMissing('login.id');
    $this->assertGuest();
    expect(SignInEntry::query()->sole()->only('result', 'two_factor', 'user_id'))->toBe([
        'result' => SignInResult::AccountNotActive,
        'two_factor' => false,
        'user_id' => $user->id,
    ]);
});

test('a user deactivated between the password and the code is refused at the code with the two-factor mark', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = User::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    deactivateByStaff($user);
    auth()->forgetGuards();

    $response = $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.not_active')])
        ->assertSessionMissing('login.id');
    $this->assertGuest();
    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'two_factor', 'user_id'))->toBe([
        'event' => SignInEvent::FailedSignIn,
        'result' => SignInResult::AccountNotActive,
        'method' => SignInMethod::Password,
        'two_factor' => true,
        'user_id' => $user->id,
    ]);
});

test('a signed-in session goes to the login page at its next request after the user is deactivated, with one session ended entry', function (): void {
    $user = User::factory()->create();
    $staff = User::factory()->create();
    signInWithPassword($user);
    $this->actingAs($staff);
    DeactivateUser::make()->execute($staff, $user, 'Left the organization.');
    auth()->forgetGuards();

    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('login'));
    $this->assertGuest();
    expect(SignInEntry::query()->orderBy('id')->pluck('event')->all())->toBe([SignInEvent::SignIn, SignInEvent::SessionEnded])
        ->and(SignInEntry::query()->where('event', SignInEvent::SessionEnded)->sole()->ended_by_id)->toBe($staff->id);
});

test('a session from before a deactivation stays ended after the user is activated', function (): void {
    $user = User::factory()->create();
    signInWithPassword($user);
    deactivateByStaff($user);
    activateByStaff($user);
    auth()->forgetGuards();

    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a user who signs in again after activation stays signed in', function (): void {
    $user = User::factory()->create();
    signInWithPassword($user);
    deactivateByStaff($user);
    activateByStaff($user);
    $this->flushSession();
    signInWithPassword($user);
    auth()->forgetGuards();

    $response = $this->get(route('dashboard'));

    $response->assertOk();
    $this->assertAuthenticatedAs($user);
});

test('a deactivated user gets the reset link response of an unknown email, and no token and no email', function (): void {
    $this->skipUnlessFeature(Feature::PasswordReset);
    Notification::fake();
    $user = User::factory()->deactivated()->create();

    $deactivated = $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email]);
    $unknown = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'unknown@example.com']);

    $deactivated->assertRedirect(route('password.request'))->assertSessionHasErrors(['email' => __('passwords.user')]);
    $unknown->assertRedirect(route('password.request'))->assertSessionHasErrors(['email' => __('passwords.user')]);
    $this->assertDatabaseCount('password_reset_tokens', 0);
    Notification::assertNothingSent();
});

test('a reset link from before a deactivation does not reset the password', function (): void {
    $this->skipUnlessFeature(Feature::PasswordReset);
    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);
    deactivateByStaff($user);

    $response = $this->from(route('password.reset', $token))->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertSessionHasErrors(['email' => __('passwords.user')]);

    expect(Hash::check('password', (string) $user->fresh()?->password))->toBeTrue();
});
