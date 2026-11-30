<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use Dom\HTMLDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;
use Tests\Fixtures\Livewire\ConfirmsIdentityHost;

const SSO_CONFIRMATION_LINK = 'Confirm with identity provider';

const PASSWORD_CONFIRMATION_FORM = 'data-test="confirm-password-button"';

function confirmingUserWithoutPasswordOnPage(): User
{
    $user = User::factory()->create();
    $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);

    return $user;
}

function confirmPagePasskey(User $user): void
{
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
}

function confirmPageDividers(TestResponse $response): int
{
    return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR)->querySelectorAll('[data-flux-separator]')->length;
}

function registerConfirmationTestRoutes(): void
{
    Route::middleware(['web', 'auth'])->get('sso-confirm-test', function (): RedirectResponse {
        IdentityConfirmation::record(SsoConfirmationMethod::Sso);

        return redirect()->intended('/');
    })->name('sso.confirm');

    Route::middleware(['web', 'auth', 'password.confirm'])->get('password-confirm-test', fn (): string => 'confirmed');

    Route::getRoutes()->refreshNameLookups();
}

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
});

test('the identity confirmation page can be rendered', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('password.confirm'));

    $response->assertOk();
});

test('the identity confirmation page shows the passkey button when passkeys are on', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = User::factory()->create();
    confirmPagePasskey($user);

    $this->actingAs($user)->get(route('password.confirm'))->assertOk()->assertSee(__('user/passkeys.confirm.button'));
});

test('the identity confirmation page opens without the passkey button when passkeys are off', function (): void {
    $this->disableFeature(Feature::Passkeys);

    $this->actingAs(User::factory()->create())->get(route('password.confirm'))->assertOk()->assertDontSee(__('user/passkeys.confirm.button'));
});

test('a confirmation by password takes the impersonator password while impersonating', function (): void {
    $impersonator = User::factory()->create(['password' => 'impersonator-password']);
    Impersonation::begin($impersonator, 'https://example.test/start');

    $response = $this->actingAs(User::factory()->create())->post(route('password.confirm.store'), ['password' => 'impersonator-password']);

    $response->assertSessionHasNoErrors();

    expect(session()->has('auth.password_confirmed_at'))->toBeTrue();
});

test('a confirmation by password refuses the impersonated user password while impersonating', function (): void {
    Impersonation::begin(User::factory()->create(['password' => 'impersonator-password']), 'https://example.test/start');

    $response = $this->actingAs(User::factory()->create())->post(route('password.confirm.store'), ['password' => 'password']);

    $response->assertSessionHasErrors('password');
});

test('a confirmation by password takes the user own password otherwise', function (): void {
    $response = $this->actingAs(User::factory()->create())->post(route('password.confirm.store'), ['password' => 'password']);

    $response->assertSessionHasNoErrors();
});

test('a right password records a confirmation by password', function (): void {
    $this->actingAs(User::factory()->create())->post(route('password.confirm.store'), ['password' => 'password']);

    expect(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeTrue();
});

test('a wrong password records no confirmation by any method', function (): void {
    $this->actingAs(User::factory()->create())->post(route('password.confirm.store'), ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password');

    expect(session()->has('auth.identity_confirmed_at'))->toBeFalse();
});

test('the confirm page shows the confirmation methods in config order with one divider between two methods', function (): void {
    config()->set('system.identity_confirmation.methods', [SsoConfirmationMethod::class, ConfirmationMethod::class]);

    $response = $this->actingAs(User::factory()->create())->get(route('password.confirm'));

    $response->assertOk()->assertSeeInOrder([SSO_CONFIRMATION_LINK, __('auth/confirm-identity.separator'), PASSWORD_CONFIRMATION_FORM], false);

    expect(confirmPageDividers($response))->toBe(1);
});

test('the confirm page follows a changed config order', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $this->actingAs(User::factory()->create())->get(route('password.confirm'))
        ->assertOk()
        ->assertSeeInOrder([PASSWORD_CONFIRMATION_FORM, __('auth/confirm-identity.separator'), SSO_CONFIRMATION_LINK], false);
});

test('a user without a password sees the other methods but no password form', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $response = $this->actingAs(confirmingUserWithoutPasswordOnPage())->get(route('password.confirm'));

    $response->assertOk()->assertSee(SSO_CONFIRMATION_LINK)->assertDontSee(PASSWORD_CONFIRMATION_FORM, false);

    expect(confirmPageDividers($response))->toBe(0);
});

test('during impersonation the password of the impersonator decides the password form', function (): void {
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');

    $this->actingAs(confirmingUserWithoutPasswordOnPage())->get(route('password.confirm'))
        ->assertOk()
        ->assertSee(PASSWORD_CONFIRMATION_FORM, false);
});

test('during impersonation an impersonator without a password gets no password form', function (): void {
    $impersonator = User::factory()->create();
    DB::table('users')->where('id', $impersonator->id)->update(['password' => '']);
    Impersonation::begin($impersonator, 'https://example.test/start');

    $this->actingAs(User::factory()->create())->get(route('password.confirm'))
        ->assertOk()
        ->assertDontSee(PASSWORD_CONFIRMATION_FORM, false)
        ->assertSee(__('auth/confirm-identity.none'));
});

test('during impersonation the confirm page hides the passkey button', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = User::factory()->create();
    confirmPagePasskey($user);
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');

    $this->actingAs($user)->get(route('password.confirm'))
        ->assertOk()
        ->assertDontSee(__('user/passkeys.confirm.button'))
        ->assertSee(PASSWORD_CONFIRMATION_FORM, false);
});

test('a method in the query shows only that method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $response = $this->actingAs(User::factory()->create())->get(route('password.confirm', ['method' => 'sso']));

    $response->assertOk()->assertSee(SSO_CONFIRMATION_LINK)->assertDontSee(PASSWORD_CONFIRMATION_FORM, false);

    expect(confirmPageDividers($response))->toBe(0);
});

test('the passkey and the password of the kit show with one divider between them', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = User::factory()->create();
    confirmPagePasskey($user);

    $response = $this->actingAs($user)->get(route('password.confirm'));

    $response->assertOk()->assertSeeInOrder([__('user/passkeys.confirm.button'), __('auth/confirm-identity.separator'), PASSWORD_CONFIRMATION_FORM], false);

    expect(substr_count((string) $response->getContent(), '>'.__('auth/confirm-identity.separator').'<'))->toBe(1)
        ->and(confirmPageDividers($response))->toBe(1);
});

test('a method in the query that is not a string shows every available method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $this->actingAs(User::factory()->create())->get(route('password.confirm', ['method' => ['x']]))
        ->assertOk()
        ->assertSee(SSO_CONFIRMATION_LINK)
        ->assertSee(PASSWORD_CONFIRMATION_FORM, false);
});

test('an unknown method in the query shows every available method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $this->actingAs(User::factory()->create())->get(route('password.confirm', ['method' => 'retired']))
        ->assertOk()
        ->assertSee(SSO_CONFIRMATION_LINK)
        ->assertSee(PASSWORD_CONFIRMATION_FORM, false);
});

test('a method in the query that the user cannot use shows that no method is available', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $this->actingAs(confirmingUserWithoutPasswordOnPage())->get(route('password.confirm', ['method' => 'password']))
        ->assertOk()
        ->assertSee(__('auth/confirm-identity.none'))
        ->assertDontSee(SSO_CONFIRMATION_LINK)
        ->assertDontSee(PASSWORD_CONFIRMATION_FORM, false);
});

test('a user with no available method sees that no method is available', function (): void {
    $this->actingAs(confirmingUserWithoutPasswordOnPage())->get(route('password.confirm'))
        ->assertOk()
        ->assertSee(__('auth/confirm-identity.none'));
});

test('a confirmation on the route of an app method returns to the action and passes every check', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    registerConfirmationTestRoutes();
    $this->actingAs(User::factory()->create());

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runSsoAction')
        ->assertRedirect(route('password.confirm', ['method' => 'sso']));

    $this->get(route('password.confirm', ['method' => 'sso']))
        ->assertOk()
        ->assertSee('href="'.route('sso.confirm').'"', false);

    $this->get(route('sso.confirm'))->assertRedirect(route('settings', ['tab' => 'security']));

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runSsoAction')
        ->assertSet('ssoActionRan', true)
        ->call('runPlainAction')
        ->assertSet('plainActionRan', true);

    $this->get('password-confirm-test')->assertOk();
});

test('a confirmation by password passes the password.confirm middleware but not an action that needs an app method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    registerConfirmationTestRoutes();
    $this->actingAs(User::factory()->create());

    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runSsoAction')
        ->assertRedirect(route('password.confirm', ['method' => 'sso']))
        ->assertSet('ssoActionRan', false);

    $this->get('password-confirm-test')->assertOk();
});
