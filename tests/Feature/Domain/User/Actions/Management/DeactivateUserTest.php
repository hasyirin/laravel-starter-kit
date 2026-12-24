<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Actions\Management\ActivateUser;
use App\Domain\User\Actions\Management\DeactivateUser;
use App\Domain\User\Actions\Session\EndAllSessions;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserSession;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

test('deactivating a user records the time, the reason and the actor', function (): void {
    $this->freezeSecond();
    $actor = User::factory()->create();
    $user = User::factory()->create();

    DeactivateUser::make()->execute($actor, $user, 'Left the organization.');

    $user = $user->fresh();
    $action = $user->action(Act::Deactivate);

    expect($user->status)->toBe(UserStatus::Deactivated)
        ->and($user->deactivated_at?->equalTo(now()))->toBeTrue()
        ->and($user->deactivation_reason)->toBe('Left the organization.')
        ->and($action?->actor->is($actor))->toBeTrue()
        ->and($action?->acted_at->equalTo(now()))->toBeTrue();
});

test('a deactivated user has all their sessions ended by the staff at the browser, also where they are impersonated or impersonate someone', function (): void {
    $staff = User::factory()->create();
    $user = User::factory()->create();
    UserSession::factory()->count(2)->forUser($user)->create();
    UserSession::factory()->forUser($user)->impersonatedBy(User::factory()->create())->create();
    UserSession::factory()->impersonatedBy($user)->create();
    $staffSession = UserSession::factory()->forUser($staff)->create();
    $this->actingAs($staff);

    DeactivateUser::make()->execute($staff, $user, 'Left the organization.');

    expect(UserSession::query()->pluck('id')->all())->toBe([$staffSession->id])
        ->and(SignInEntry::query()->where('event', SignInEvent::SessionEnded)->pluck('ended_by_id')->all())->toBe([$staff->id, $staff->id, $staff->id, $staff->id]);
});

test('a deactivation that fails to end the sessions keeps the user active', function (): void {
    $user = User::factory()->create();
    $this->mock(EndAllSessions::class)->shouldReceive('execute')->andThrow(new RuntimeException('Ending failed.'));

    expect(fn () => DeactivateUser::make()->execute(User::factory()->create(), $user, 'Reason.'))->toThrow(RuntimeException::class, 'Ending failed.');

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('deactivating a deactivated user keeps the first deactivation and ends no session', function (): void {
    $user = User::factory()->deactivated()->create(['deactivation_reason' => 'First reason.']);
    $deactivatedAt = $user->deactivated_at;
    $session = UserSession::factory()->forUser($user)->create();

    DeactivateUser::make()->execute(User::factory()->create(), $user, 'Second reason.');

    $user = $user->fresh();

    expect($user->deactivation_reason)->toBe('First reason.')
        ->and($user->deactivated_at?->equalTo($deactivatedAt))->toBeTrue()
        ->and(UserSession::query()->pluck('id')->all())->toBe([$session->id])
        ->and(SignInEntry::query()->count())->toBe(0);
});

test('deactivating a user again after activation ends their sessions again and records the new actor', function (): void {
    $firstActor = User::factory()->create();
    $secondActor = User::factory()->create();
    $user = User::factory()->create();
    DeactivateUser::make()->execute($firstActor, $user, 'First reason.');
    ActivateUser::make()->execute($firstActor, $user);
    UserSession::factory()->forUser($user)->create();

    DeactivateUser::make()->execute($secondActor, $user, 'Second reason.');

    $user = $user->fresh();

    expect(UserSession::query()->count())->toBe(0)
        ->and($user->deactivation_reason)->toBe('Second reason.')
        ->and($user->action(Act::Deactivate)?->actor->is($secondActor))->toBeTrue();
});

test('after deactivation the same user instance shows the deactivation action', function (): void {
    $actor = User::factory()->create();
    $user = User::factory()->create();
    $user->load('actions');

    DeactivateUser::make()->execute($actor, $user, 'Reason.');

    expect($user->acted(Act::Deactivate))->toBeTrue()
        ->and($user->action(Act::Deactivate)?->actor->is($actor))->toBeTrue();
});

test('a user cannot deactivate themselves', function (): void {
    $user = User::factory()->create();

    expect(fn () => DeactivateUser::make()->execute($user, $user, 'Reason.'))->toThrow(AuthorizationException::class);
    expect($user->fresh()->deactivated_at)->toBeNull();
});

test('during an impersonation the impersonated user cannot deactivate the impersonator', function (): void {
    Notification::fake();
    $impersonator = User::factory()->create();
    $impersonated = User::factory()->create();
    UserSession::factory()->forUser($impersonator)->create();
    Impersonation::begin($impersonator, signedInPage());
    $this->actingAs($impersonated);

    expect(fn () => DeactivateUser::make()->execute($impersonated, $impersonator, 'Reason.'))->toThrow(AuthorizationException::class);

    Notification::assertNothingSent();
    expect($impersonator->fresh()->deactivated_at)->toBeNull()
        ->and(UserSession::query()->where('user_id', $impersonator->id)->count())->toBe(1);
});

test('during an impersonation the impersonated user deactivates a third user, and stays the actor', function (): void {
    $impersonator = User::factory()->create();
    $impersonated = User::factory()->create();
    $user = User::factory()->create();
    Impersonation::begin($impersonator, signedInPage());
    $this->actingAs($impersonated);

    DeactivateUser::make()->execute($impersonated, $user, 'Reason.');

    $user = $user->fresh();
    $entry = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->sole();

    expect($user->status)->toBe(UserStatus::Deactivated)
        ->and($user->action(Act::Deactivate)?->actor_id)->toBe($impersonated->id)
        ->and($entry->causer?->is($impersonated))->toBeTrue()
        ->and($entry->getProperty('impersonator_id'))->toBe($impersonator->id);
});

test('a user without bypass-authorization cannot deactivate a user who has it', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));

    expect(fn () => DeactivateUser::make()->execute(User::factory()->create(), $user, 'Reason.'))->toThrow(AuthorizationException::class);
    expect($user->fresh()->deactivated_at)->toBeNull();
});

test('a user with bypass-authorization can deactivate a user who has it', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    $user = User::factory()->create();
    grantPermissions($actor, $bypass);
    grantPermissions($user, $bypass);

    DeactivateUser::make()->execute($actor, $user, 'Reason.');

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the audit log records the deactivation with its reason', function (): void {
    $user = User::factory()->create();

    DeactivateUser::make()->execute(User::factory()->create(), $user, 'Left the organization.');

    $attributes = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->sole()->attribute_changes?->get('attributes');

    expect($attributes)->toHaveKeys(['deactivated_at', 'deactivation_reason'])
        ->and($attributes['deactivation_reason'])->toBe('Left the organization.');
});

test('a deactivated user is not deleted, and their actions still show their name', function (): void {
    $actor = User::factory()->create(['name' => 'Aminah']);
    $user = User::factory()->create();
    DeactivateUser::make()->execute($actor, $user, 'Reason.');

    DeactivateUser::make()->execute(User::factory()->create(), $actor, 'Reason.');

    expect(User::query()->find($actor->id))->not->toBeNull()
        ->and($user->fresh()->action(Act::Deactivate)?->actor_name)->toBe('Aminah');
});
