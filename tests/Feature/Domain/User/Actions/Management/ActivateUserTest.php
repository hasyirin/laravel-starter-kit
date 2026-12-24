<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Actions\Management\ActivateUser;
use App\Domain\User\Actions\Management\DeactivateUser;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

test('activating a user clears the deactivation', function (): void {
    $actor = User::factory()->create();
    $user = User::factory()->create();
    DeactivateUser::make()->execute($actor, $user, 'Reason.');

    ActivateUser::make()->execute($actor, $user);

    $user = $user->fresh();

    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->deactivated_at)->toBeNull()
        ->and($user->deactivation_reason)->toBeNull()
        ->and($user->acted(Act::Deactivate))->toBeFalse();
});

test('activating an active user changes nothing', function (): void {
    $user = User::factory()->create();

    ActivateUser::make()->execute(User::factory()->create(), $user);

    expect(Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->exists())->toBeFalse()
        ->and($user->fresh()->acted(Act::Deactivate))->toBeFalse();
});

test('after activation the same user instance no longer shows the deactivation action', function (): void {
    $actor = User::factory()->create();
    $user = User::factory()->create();
    DeactivateUser::make()->execute($actor, $user, 'Reason.');
    $user->load('actions');

    ActivateUser::make()->execute($actor, $user);

    expect($user->acted(Act::Deactivate))->toBeFalse()
        ->and($user->action(Act::Deactivate))->toBeNull();
});

test('a user cannot activate themselves', function (): void {
    $user = User::factory()->deactivated()->create();

    expect(fn () => ActivateUser::make()->execute($user, $user))->toThrow(AuthorizationException::class);
    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('during an impersonation the impersonated user cannot activate the impersonator', function (): void {
    Notification::fake();
    $impersonator = User::factory()->deactivated()->create();
    $impersonated = User::factory()->create();
    Impersonation::begin($impersonator, signedInPage());
    $this->actingAs($impersonated);

    expect(fn () => ActivateUser::make()->execute($impersonated, $impersonator))->toThrow(AuthorizationException::class);

    Notification::assertNothingSent();
    expect($impersonator->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('during an impersonation the impersonated user activates a third user', function (): void {
    $impersonated = User::factory()->create();
    $user = User::factory()->deactivated()->create();
    Impersonation::begin(User::factory()->create(), signedInPage());
    $this->actingAs($impersonated);

    ActivateUser::make()->execute($impersonated, $user);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('a user without bypass-authorization cannot activate a user who has it', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->deactivated()->create();
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));

    expect(fn () => ActivateUser::make()->execute(User::factory()->create(), $user))->toThrow(AuthorizationException::class);
    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the audit log records the activation', function (): void {
    $user = User::factory()->deactivated()->create(['deactivation_reason' => 'Reason.']);

    ActivateUser::make()->execute(User::factory()->create(), $user);

    $changes = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->sole()->attribute_changes;

    expect($changes?->get('attributes'))->toBe(['deactivated_at' => null, 'deactivation_reason' => null])
        ->and($changes?->get('old')['deactivation_reason'])->toBe('Reason.');
});
