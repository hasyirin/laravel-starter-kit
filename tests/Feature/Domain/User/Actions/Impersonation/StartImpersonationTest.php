<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Support\Intercept;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Actions\Impersonation\StartImpersonation;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);

    $this->impersonator = User::factory()->create();
    $this->user = User::factory()->create();
    grantPermissions($this->impersonator, 'internal.controls.users.impersonate', 'internal.controls.users.update');

    $this->actingAs($this->impersonator);
});

test('starting signs in as the impersonated user', function (): void {
    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect(auth()->id())->toBe($this->user->id)
        ->and(Impersonation::impersonatorId())->toBe($this->impersonator->id)
        ->and(Impersonation::startUrl())->toBe('https://example.test/start');
});

test('starting records one impersonation start entry of the impersonated user with the impersonator, and no sign-in entry', function (): void {
    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect(SignInEntry::query()->sole()->only('event', 'result', 'method', 'user_id', 'impersonator_id'))->toBe([
        'event' => SignInEvent::ImpersonationStarted,
        'result' => null,
        'method' => null,
        'user_id' => $this->user->id,
        'impersonator_id' => $this->impersonator->id,
    ]);
});

test('a refused start records no entry', function (): void {
    revokePermissions($this->impersonator, 'internal.controls.users.impersonate');

    expect(fn () => StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start'))
        ->toThrow(AuthorizationException::class);
    expect(SignInEntry::query()->count())->toBe(0);
});

test('an intercept finds the impersonator from the sign-in of the impersonation on, in the same request', function (): void {
    $duringSignIn = null;
    Event::listen(Login::class, function () use (&$duringSignIn): void {
        $duringSignIn = Intercept::user();
    });

    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect($duringSignIn?->is($this->impersonator))->toBeTrue()
        ->and(Intercept::user()?->is($this->impersonator))->toBeTrue();
});

test('starting regenerates the session id', function (): void {
    $id = session()->getId();

    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect(session()->getId())->not->toBe($id);
});

test('starting forgets the identity confirmation of each method and the intended url', function (): void {
    session()->put([
        'auth.password_confirmed_at' => now()->unix(),
        'auth.identity_confirmed_at.password' => now()->unix(),
        'url.intended' => 'https://example.test/intended',
    ]);

    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect(session()->has('auth.password_confirmed_at'))->toBeFalse()
        ->and(session()->has('auth.identity_confirmed_at'))->toBeFalse()
        ->and(session()->has('url.intended'))->toBeFalse();
});

test('starting does not remember the impersonated user', function (): void {
    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    $rememberCookies = collect(cookie()->getQueuedCookies())->filter(fn ($cookie): bool => str($cookie->getName())->startsWith('remember_') && ! $cookie->isCleared());

    expect(auth()->viaRemember())->toBeFalse()
        ->and($rememberCookies)->toBeEmpty();
});

test('starting is refused without the impersonate permission', function (): void {
    revokePermissions($this->impersonator, 'internal.controls.users.impersonate');

    expect(fn () => StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start'))
        ->toThrow(AuthorizationException::class);
    expect(auth()->id())->toBe($this->impersonator->id);
});

test('starting is refused while impersonating', function (): void {
    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect(fn () => StartImpersonation::make()->execute($this->impersonator, User::factory()->create(), 'https://example.test/start'))
        ->toThrow(AuthorizationException::class);
});

test('a user with bypass-authorization cannot impersonate themselves', function (): void {
    grantPermissions($this->impersonator, config()->string('system.permissions.bypass-authorization'));

    expect(fn () => StartImpersonation::make()->execute($this->impersonator, $this->impersonator, 'https://example.test/start'))
        ->toThrow(AuthorizationException::class);
});

test('a user with bypass-authorization cannot start a nested impersonation', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    grantPermissions($this->impersonator, $bypass);
    grantPermissions($this->user, $bypass);
    StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start');

    expect(fn () => StartImpersonation::make()->execute($this->user, User::factory()->create(), 'https://example.test/other'))
        ->toThrow(AuthorizationException::class);
    expect(Impersonation::impersonatorId())->toBe($this->impersonator->id);
});

test('a user with bypass-authorization cannot impersonate a deleted user', function (): void {
    grantPermissions($this->impersonator, config()->string('system.permissions.bypass-authorization'));
    $this->user->delete();

    expect(fn () => StartImpersonation::make()->execute($this->impersonator, $this->user, 'https://example.test/start'))
        ->toThrow(AuthorizationException::class);
});
