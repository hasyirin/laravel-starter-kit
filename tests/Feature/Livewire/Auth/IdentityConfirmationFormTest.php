<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Http\Responses\LoginResponse;
use App\Livewire\Auth\IdentityConfirmationForm;
use Dom\HTMLDocument;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

const FORM_PASSWORD_BUTTON = 'data-test="confirm-password-button"';

const FORM_SSO_LINK = 'Confirm with identity provider';

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
});

test('the form shows each available method in config order with one divider between two methods', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class)
        ->assertSeeInOrder([FORM_PASSWORD_BUTTON, __('auth/confirm-identity.separator'), FORM_SSO_LINK], false);
});

test('the form shows only the method of its method value', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'sso'])
        ->assertSee(FORM_SSO_LINK)
        ->assertDontSee(FORM_PASSWORD_BUTTON, false)
        ->assertDontSee(__('auth/confirm-identity.separator'));
});

test('the form shows every available method for an unknown method value', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'retired'])
        ->assertSee(FORM_SSO_LINK)
        ->assertSee(FORM_PASSWORD_BUTTON, false);
});

test('the form says that no method is available when the person can use none', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'passkey'])
        ->assertSee(__('auth/confirm-identity.none'));
});

test('a right password without a host records a confirmation by password and goes to the intended page', function (): void {
    $this->actingAs(User::factory()->create());
    session()->put('url.intended', route('settings', ['tab' => 'security']));

    Livewire::test(IdentityConfirmationForm::class)
        ->set('password', 'password')
        ->call('confirmPassword')
        ->assertHasNoErrors()
        ->assertRedirect(route('settings', ['tab' => 'security']))
        ->assertNotDispatched(IdentityConfirmationForm::event());

    expect(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeTrue();
});

test('a right password without a host and without an intended page goes to the home page', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(IdentityConfirmationForm::class)
        ->set('password', 'password')
        ->call('confirmPassword')
        ->assertRedirect(LoginResponse::home($user));
});

test('a right password with a host tells the host and does not redirect', function (): void {
    $this->actingAs(User::factory()->create());
    session()->put('url.intended', route('settings', ['tab' => 'security']));

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id'])
        ->set('password', 'password')
        ->call('confirmPassword')
        ->assertDispatched(IdentityConfirmationForm::event(), host: 'host-component-id')
        ->assertNoRedirect();

    expect(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeTrue()
        ->and(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
});

test('a wrong password shows an error, clears the field, and records nothing', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id'])
        ->set('password', 'wrong-password')
        ->call('confirmPassword')
        ->assertHasErrors(['password' => __('auth.password')])
        ->assertSet('password', '')
        ->assertNotDispatched(IdentityConfirmationForm::event())
        ->assertNoRedirect();

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a sixth wrong password in one minute shows a throttle error and clears the field', function (): void {
    $this->actingAs(User::factory()->create());
    $component = Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id']);

    collect(range(1, 5))->each(fn () => $component->set('password', 'wrong-password')->call('confirmPassword'));

    $component->set('password', 'password')
        ->call('confirmPassword')
        ->assertHasErrors('password')
        ->assertSet('password', '')
        ->assertNotDispatched(IdentityConfirmationForm::event());

    expect($component->errors()->first('password'))->toStartWith(str(__('auth/confirm-identity.throttled'))->before(':seconds')->value())
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a passkey confirmation that the server recorded finishes the form', function (): void {
    $this->actingAs(User::factory()->create());
    IdentityConfirmation::record(ConfirmationMethod::Passkey);

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id'])
        ->call('confirmPasskey')
        ->assertDispatched(IdentityConfirmationForm::event(), host: 'host-component-id');
});

test('a passkey confirmation without a host goes to the intended page', function (): void {
    $this->actingAs(User::factory()->create());
    session()->put('url.intended', route('settings', ['tab' => 'security']));
    IdentityConfirmation::record(ConfirmationMethod::Passkey);

    Livewire::test(IdentityConfirmationForm::class)
        ->call('confirmPasskey')
        ->assertRedirect(route('settings', ['tab' => 'security']));
});

test('the passkey step does nothing without a passkey confirmation', function (): void {
    $this->actingAs(User::factory()->create());
    IdentityConfirmation::record(ConfirmationMethod::Password);

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id'])
        ->call('confirmPasskey')
        ->assertNotDispatched(IdentityConfirmationForm::event())
        ->assertNoRedirect();
});

test('the passkey method of the form tells the form after the passkey check', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = User::factory()->create();
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
    $this->actingAs($user);

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'passkey'])
        ->assertSee(__('user/passkeys.confirm.button'))
        ->assertSeeHtml('x-on:passkey-confirmed="$wire.confirmPasskey()"');
});

test('the browser cannot change the host or the method value of the form', function (string $property): void {
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test(IdentityConfirmationForm::class)->set($property, 'other'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['host', 'method']);

test('the password field gets the focus only when the password is the first method', function (array $methods, bool $focused): void {
    config()->set('system.identity_confirmation.methods', $methods);
    $this->actingAs(User::factory()->create());

    $document = HTMLDocument::createFromString(Livewire::test(IdentityConfirmationForm::class)->html(), LIBXML_NOERROR);

    expect($document->querySelector('input[name="password"]')?->hasAttribute('autofocus'))->toBe($focused);
})->with([
    'password first' => [[ConfirmationMethod::class, SsoConfirmationMethod::class], true],
    'an app method first' => [[SsoConfirmationMethod::class, ConfirmationMethod::class], false],
]);

test('a method that confirms outside the app sends the person to its URL from the page and keeps the intended page', function (): void {
    SsoConfirmationMethod::registerRoute();
    $this->actingAs(User::factory()->create());
    session()->put('url.intended', route('settings', ['tab' => 'security']));

    Livewire::test(IdentityConfirmationForm::class)
        ->assertSeeHtml('wire:click="confirmElsewhere(\'sso\')"')
        ->call('confirmElsewhere', 'sso')
        ->assertRedirect(route('sso.confirm'))
        ->assertNotDispatched(IdentityConfirmationForm::redirectEvent());

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
});

test('a method that confirms outside the app tells the host from the dialog and does not redirect', function (): void {
    SsoConfirmationMethod::registerRoute();
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id', 'method' => 'sso'])
        ->call('confirmElsewhere', 'sso')
        ->assertDispatched(IdentityConfirmationForm::redirectEvent(), host: 'host-component-id', method: 'sso')
        ->assertNoRedirect();
});

test('a method value that cannot confirm outside the app does nothing', function (?string $only, string $method): void {
    SsoConfirmationMethod::registerRoute();
    $this->actingAs(User::factory()->create());

    foreach ([null, 'host-component-id'] as $host) {
        Livewire::test(IdentityConfirmationForm::class, ['host' => $host, 'method' => $only])
            ->call('confirmElsewhere', $method)
            ->assertNotDispatched(IdentityConfirmationForm::redirectEvent())
            ->assertNoRedirect();
    }
})->with([
    'a method that confirms on the page' => [null, 'password'],
    'a method that the person cannot use' => [null, 'passkey'],
    'an unknown method' => [null, 'retired'],
    'another method than the one the action needs' => ['password', 'sso'],
]);
