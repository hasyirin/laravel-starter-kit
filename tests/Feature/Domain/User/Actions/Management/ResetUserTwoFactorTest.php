<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Actions\Management\ResetUserTwoFactor;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserSession;
use App\Domain\User\Notifications\TwoFactorWasReset;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
});

test('the reset clears the secret, the recovery codes, and the confirmation time', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    expect(ResetUserTwoFactor::make()->execute(User::factory()->create(), $user))->toBeTrue();

    $user = $user->fresh();

    expect($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull();
});

test('the reset emails the user', function (): void {
    Notification::fake();
    $user = User::factory()->withTwoFactor()->create();

    ResetUserTwoFactor::make()->execute(User::factory()->create(), $user);

    Notification::assertSentTo($user, TwoFactorWasReset::class);
});

test('the reset email goes out on the queue after the commit', function (): void {
    Queue::fake();
    $user = User::factory()->withTwoFactor()->create();

    ResetUserTwoFactor::make()->execute(User::factory()->create(), $user);

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof TwoFactorWasReset && $job->afterCommit === true);
});

test('the audit log records who reset the two-factor authentication, and holds no secret', function (): void {
    $actor = User::factory()->create();
    $user = User::factory()->withTwoFactor()->create();
    $secret = (string) $user->two_factor_secret;
    $recoveryCodes = (string) $user->two_factor_recovery_codes;
    $this->actingAs($actor);

    ResetUserTwoFactor::make()->execute($actor, $user);

    $entry = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->sole();
    $logged = (string) json_encode($entry->toArray(), JSON_UNESCAPED_SLASHES);

    expect($entry->causer?->is($actor))->toBeTrue()
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['two_factor_confirmed_at' => null])
        ->and($entry->attribute_changes?->get('old'))->toHaveKey('two_factor_confirmed_at')
        ->and($logged)->not->toContain('two_factor_secret')
        ->and($logged)->not->toContain('two_factor_recovery_codes')
        ->and($logged)->not->toContain($secret)
        ->and($logged)->not->toContain($recoveryCodes);
});

test('a user without two-factor authentication has nothing to reset', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    expect(ResetUserTwoFactor::make()->execute(User::factory()->create(), $user))->toBeFalse();

    Notification::assertNothingSent();
});

test('a setup that the user never confirmed is not reset when two-factor authentication needs a confirmation', function (): void {
    Notification::fake();
    $user = User::factory()->withTwoFactor()->create(['two_factor_confirmed_at' => null]);

    expect(ResetUserTwoFactor::make()->execute(User::factory()->create(), $user))->toBeFalse();

    Notification::assertNothingSent();
    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

test('nothing is reset when two-factor authentication is off', function (): void {
    Notification::fake();
    $user = User::factory()->withTwoFactor()->create();
    $this->disableFeature(Feature::TwoFactorAuthentication);

    expect(ResetUserTwoFactor::make()->execute(User::factory()->create(), $user))->toBeFalse();

    Notification::assertNothingSent();
    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

test('the reset ends no session of the user', function (): void {
    $user = User::factory()->withTwoFactor()->create();
    UserSession::factory()->forUser($user)->count(2)->create();

    ResetUserTwoFactor::make()->execute(User::factory()->create(), $user);

    expect(UserSession::query()->where('user_id', $user->id)->count())->toBe(2);
});

test('an actor cannot reset their own two-factor authentication', function (): void {
    Notification::fake();
    $actor = User::factory()->withTwoFactor()->create();

    expect(fn (): bool => ResetUserTwoFactor::make()->execute($actor, $actor))->toThrow(AuthorizationException::class);

    Notification::assertNothingSent();
    expect($actor->fresh()->two_factor_secret)->not->toBeNull();
});

test('only an actor with bypass-authorization can reset a user who has it', function (): void {
    $this->seed(PermissionSeeder::class);
    $bypass = config()->string('system.permissions.bypass-authorization');
    $actor = User::factory()->create();
    $user = User::factory()->withTwoFactor()->create();
    grantPermissions($user, $bypass);

    expect(fn (): bool => ResetUserTwoFactor::make()->execute($actor, $user))->toThrow(AuthorizationException::class);
    expect($user->fresh()->two_factor_secret)->not->toBeNull();

    grantPermissions($actor, $bypass);

    expect(ResetUserTwoFactor::make()->execute($actor->fresh(), $user->fresh()))->toBeTrue();
    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('an impersonator cannot reset their own two-factor authentication through the impersonated user', function (): void {
    Notification::fake();
    $impersonator = User::factory()->withTwoFactor()->create();
    $impersonated = User::factory()->create();
    Impersonation::begin($impersonator, signedInPage());
    $this->actingAs($impersonated);

    expect(fn (): bool => ResetUserTwoFactor::make()->execute($impersonated, $impersonator))->toThrow(AuthorizationException::class);

    Notification::assertNothingSent();
    expect($impersonator->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('during an impersonation the impersonated user resets the two-factor authentication of a third user', function (): void {
    $impersonated = User::factory()->create();
    $user = User::factory()->withTwoFactor()->create();
    Impersonation::begin(User::factory()->create(), signedInPage());
    $this->actingAs($impersonated);

    expect(ResetUserTwoFactor::make()->execute($impersonated, $user))->toBeTrue();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('a deleted user cannot be reset', function (): void {
    Notification::fake();
    $user = User::factory()->withTwoFactor()->create();
    $secret = $user->two_factor_secret;
    $user->delete();

    expect(fn (): bool => ResetUserTwoFactor::make()->execute(User::factory()->create(), $user))->toThrow(AuthorizationException::class);

    Notification::assertNothingSent();
    expect(User::withTrashed()->find($user->id)?->two_factor_secret)->toBe($secret);
});

test('a deactivated user can be reset', function (): void {
    $user = User::factory()->deactivated()->withTwoFactor()->create();

    expect(ResetUserTwoFactor::make()->execute(User::factory()->create(), $user))->toBeTrue();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});
