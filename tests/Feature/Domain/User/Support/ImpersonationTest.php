<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

test('beginning an impersonation stores the impersonator and the start url', function (): void {
    $impersonator = User::factory()->create();

    Impersonation::begin($impersonator, 'https://example.test/start');

    expect(Impersonation::active())->toBeTrue()
        ->and(Impersonation::impersonatorId())->toBe($impersonator->id)
        ->and(Impersonation::impersonator()?->is($impersonator))->toBeTrue()
        ->and(Impersonation::startUrl())->toBe('https://example.test/start');
});

test('ending an impersonation forgets the impersonator and the start url', function (): void {
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');

    Impersonation::end();

    expect(Impersonation::active())->toBeFalse()
        ->and(Impersonation::impersonatorId())->toBeNull()
        ->and(Impersonation::startUrl())->toBeNull();
});

test('a deleted impersonator is not found', function (): void {
    $impersonator = User::factory()->create();
    Impersonation::begin($impersonator, 'https://example.test/start');

    $impersonator->delete();

    expect(Impersonation::impersonator())->toBeNull();
});

test('the person at the browser is the impersonator during an impersonation, and the signed-in user otherwise', function (): void {
    $impersonator = User::factory()->create();
    $user = User::factory()->create();

    expect(Impersonation::personAtBrowser())->toBeNull();

    $this->actingAs($user);

    expect(Impersonation::personAtBrowser()?->is($user))->toBeTrue();

    Impersonation::begin($impersonator, 'https://example.test/start');

    expect(Impersonation::personAtBrowser()?->is($impersonator))->toBeTrue();
});

test('impersonation is allowed only by the policy and never to yourself, a deleted user, or while impersonating, also with bypass', function (): void {
    $this->seed(PermissionSeeder::class);
    $impersonator = User::factory()->create();
    $user = User::factory()->create();

    expect(Impersonation::allows($impersonator, $user))->toBeFalse();

    grantPermissions($impersonator, config()->string('system.permissions.bypass-authorization'));

    expect(Impersonation::allows($impersonator, $user))->toBeTrue()
        ->and(Impersonation::allows($impersonator, $impersonator))->toBeFalse();

    Impersonation::begin($impersonator, 'https://example.test/start');

    expect(Impersonation::allows($impersonator, $user))->toBeFalse();

    Impersonation::end();
    $user->delete();

    expect(Impersonation::allows($impersonator, $user))->toBeFalse();
});

test('impersonation of a deactivated user is not allowed, also with bypass', function (): void {
    $this->seed(PermissionSeeder::class);
    $impersonator = User::factory()->create();
    grantPermissions($impersonator, config()->string('system.permissions.bypass-authorization'));

    $allowed = Impersonation::allows($impersonator, User::factory()->deactivated()->create());

    expect($allowed)->toBeFalse();
});

test('an action targets self on the account of the actor, and during an impersonation also on the account of the impersonator', function (): void {
    $impersonator = User::factory()->create();
    $actor = User::factory()->create();
    $other = User::factory()->create();

    expect(Impersonation::targetsSelf($actor, $actor))->toBeTrue()
        ->and(Impersonation::targetsSelf($actor, $impersonator))->toBeFalse()
        ->and(Impersonation::targetsSelf($actor, $other))->toBeFalse();

    Impersonation::begin($impersonator, 'https://example.test/start');

    expect(Impersonation::targetsSelf($actor, $actor))->toBeTrue()
        ->and(Impersonation::targetsSelf($actor, $impersonator))->toBeTrue()
        ->and(Impersonation::targetsSelf($actor, $other))->toBeFalse();
});

test('an unsaved user is not the impersonator when no impersonation runs', function (): void {
    expect(Impersonation::targetsSelf(User::factory()->create(), User::factory()->make()))->toBeFalse();
});

test('a role counts as held by self when the actor holds it, and during an impersonation also when the impersonator holds it', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $impersonator = User::factory()->create();
    $actor = User::factory()->create();
    grantRoles($impersonator, $role);

    expect(Impersonation::selfHolds($actor, $role))->toBeFalse();

    Impersonation::begin($impersonator, 'https://example.test/start');

    expect(Impersonation::selfHolds($actor, $role))->toBeTrue()
        ->and(Impersonation::selfHolds($actor, Role::query()->create(['name' => 'viewer'])))->toBeFalse();

    grantRoles($actor, 'viewer');

    expect(Impersonation::selfHolds($actor->fresh(), Role::findByName('viewer')))->toBeTrue();
});

test('a role check of self loads the impersonator only during an impersonation, once for each check', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $impersonator = User::factory()->create();
    $actor = User::factory()->create();
    $actor->hasRole($role);

    $userQueries = collect();
    DB::listen(fn (QueryExecuted $query) => preg_match('/from\W+users\W/', $query->sql) === 1 ? $userQueries->push($query->sql) : null);

    Impersonation::selfHolds($actor, $role);

    expect($userQueries)->toBeEmpty();

    Impersonation::begin($impersonator, 'https://example.test/start');
    Impersonation::selfHolds($actor, $role);

    expect($userQueries)->toHaveCount(1);
});

test('a role check of self does not fail when the impersonator no longer exists', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $impersonator = User::factory()->create();
    grantRoles($impersonator, $role);
    Impersonation::begin($impersonator, 'https://example.test/start');
    $impersonator->delete();

    expect(Impersonation::selfHolds(User::factory()->create(), $role))->toBeFalse();
});

test('the self check runs no query', function (): void {
    $impersonator = User::factory()->create();
    $actor = User::factory()->create();
    $other = User::factory()->create();
    Impersonation::begin($impersonator, 'https://example.test/start');
    DB::enableQueryLog();

    Impersonation::targetsSelf($actor, $impersonator);
    Impersonation::targetsSelf($actor, $other);

    expect(DB::getQueryLog())->toBeEmpty();
});

test('becoming a user signs in as that user and counts as becoming only during the sign-in', function (): void {
    $user = User::factory()->create();
    $duringSignIn = null;
    Event::listen(Login::class, function () use (&$duringSignIn): void {
        $duringSignIn = Impersonation::becoming();
    });

    Impersonation::become($user);

    expect(auth()->id())->toBe($user->id)
        ->and($duringSignIn)->toBeTrue()
        ->and(Impersonation::becoming())->toBeFalse();
});

test('a failed sign-in while becoming a user no longer counts as becoming', function (): void {
    Event::listen(Login::class, function (): never {
        throw new RuntimeException('The sign-in failed.');
    });

    expect(fn () => Impersonation::become(User::factory()->create()))->toThrow(RuntimeException::class, 'The sign-in failed.')
        ->and(Impersonation::becoming())->toBeFalse();
});
