<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use Dom\HTMLDocument;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
});

test('the identity confirmation modal starts closed and without the form', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationModal::class)
        ->assertSet('showing', false)
        ->assertDontSeeLivewire(IdentityConfirmationForm::class);
});

test('the identity confirmation modal opens on show with the host and the method value and shows the form', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationModal::class)
        ->dispatch('show', host: 'host-component-id', method: 'password')
        ->assertSet('showing', true)
        ->assertSet('host', 'host-component-id')
        ->assertSet('method', 'password')
        ->assertSee(__('auth/confirm-identity.heading'))
        ->assertSeeLivewire(IdentityConfirmationForm::class)
        ->assertSeeHtml('data-test="confirm-password-button"');
});

test('the identity confirmation modal opens on show without a method value', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationModal::class)
        ->dispatch('show', host: 'host-component-id')
        ->assertSet('showing', true)
        ->assertSet('method', null);
});

test('the identity confirmation modal closes when the form confirms the identity', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationModal::class)
        ->dispatch('show', host: 'host-component-id')
        ->dispatch(IdentityConfirmationForm::event(), host: 'host-component-id')
        ->assertSet('showing', false)
        ->assertDontSeeLivewire(IdentityConfirmationForm::class);
});

test('the browser cannot change the host or the method value of the modal', function (string $property): void {
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test(IdentityConfirmationModal::class)->set($property, 'other'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['host', 'method']);

test('each signed-in layout holds the identity confirmation modal once', function (Closure $url): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access', 'system.access');
    $this->actingAs($user);

    $response = $this->get($url())->assertOk()->assertSeeLivewire(IdentityConfirmationModal::class);

    $document = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

    expect($document->querySelectorAll('[wire\\:name="auth.identity-confirmation-modal"]')->length)->toBe(1);
})->with([
    'app' => [fn (): string => signedInPage()],
    'internal' => [fn (): string => route('internal.dashboard')],
    'system' => [fn (): string => route('system.dashboard')],
    'local' => [function (): string {
        app()->detectEnvironment(fn (): string => 'local');

        return route('docs.components');
    }],
]);

test('an Esc in the identity confirmation dialog stops at the dialog, so a dialog under it stays open', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationModal::class)
        ->assertSeeHtml('x-on:keydown.escape.stop');
});
