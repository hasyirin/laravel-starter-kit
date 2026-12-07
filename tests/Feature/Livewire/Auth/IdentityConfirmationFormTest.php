<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Http\Responses\LoginResponse;
use App\Livewire\Auth\IdentityConfirmationForm;
use Dom\HTMLDocument;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

const FORM_PASSWORD_BUTTON = 'data-test="confirm-password-button"';

const FORM_CODE_BUTTON = 'data-test="confirm-code-button"';

const FORM_PASSKEY_BUTTON = 'x-on:passkey-confirmed';

const FORM_SSO_LINK = 'Confirm with identity provider';

const FORM_USE_CODE_BUTTON = 'data-test="use-two-factor-button"';

const FORM_USE_PASSWORD_BUTTON = 'data-test="use-password-button"';

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
});

function formTwoFactorUser(): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt(resolve(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

function formCurrentCode(User $user): string
{
    return resolve(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
}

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

test('the browser cannot change the host or the method values of the form', function (string $property): void {
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test(IdentityConfirmationForm::class)->set($property, ['other']))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['host', 'methods']);

test('the password field gets the focus as the first method, also when the app lists its enum first', function (array $methods, bool $focused): void {
    config()->set('system.identity_confirmation.methods', $methods);
    $this->actingAs(User::factory()->create());

    $document = HTMLDocument::createFromString(Livewire::test(IdentityConfirmationForm::class)->html(), LIBXML_NOERROR);

    expect($document->querySelector('input[name="password"]')?->hasAttribute('autofocus'))->toBe($focused);
})->with([
    'the kit enum first' => [[ConfirmationMethod::class, SsoConfirmationMethod::class], true],
    'the app enum first' => [[SsoConfirmationMethod::class, ConfirmationMethod::class], true],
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

test('the form shows the password, the two-factor code, the passkey, and then the methods of the app', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->skipUnlessFeature(Feature::Passkeys);
    config()->set('system.identity_confirmation.methods', [SsoConfirmationMethod::class, ConfirmationMethod::class]);
    $user = formTwoFactorUser();
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
    $this->actingAs($user);

    Livewire::test(IdentityConfirmationForm::class)
        ->assertSeeInOrder([FORM_PASSWORD_BUTTON, FORM_CODE_BUTTON, FORM_PASSKEY_BUTTON, FORM_SSO_LINK], false);
});

test('the form shows the two-factor code to a person with two-factor authentication and not to a person without it', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(formTwoFactorUser());

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'two_factor'])
        ->assertSeeHtml('wire:submit="confirmCode"')
        ->assertSeeHtml(FORM_CODE_BUTTON)
        ->assertDontSeeHtml(FORM_PASSWORD_BUTTON);

    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class)->assertDontSeeHtml(FORM_CODE_BUTTON);
});

test('the code field gets the focus only when the two-factor code is the first method', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(formTwoFactorUser());

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'two_factor'])->assertSeeHtml('x-init="$nextTick(() => $el.querySelector(\'input\')?.focus())"');
    Livewire::test(IdentityConfirmationForm::class)->assertDontSeeHtml('x-init="$nextTick(() => $el.querySelector(\'input\')?.focus())"');
});

test('the form hides the password when the person can use a method in password_unless', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::TwoFactor]);
    $this->actingAs(formTwoFactorUser());

    Livewire::test(IdentityConfirmationForm::class)
        ->assertDontSeeHtml(FORM_PASSWORD_BUTTON)
        ->assertSeeInOrder([FORM_CODE_BUTTON, FORM_SSO_LINK], false)
        ->set('password', 'password')
        ->call('confirmPassword')
        ->assertHasErrors(['password' => __('auth.password')]);

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a right two-factor code without a host records a confirmation by two-factor code and goes to the intended page', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = formTwoFactorUser();
    $this->actingAs($user);
    session()->put('url.intended', route('settings', ['tab' => 'security']));

    Livewire::test(IdentityConfirmationForm::class)
        ->set('code', formCurrentCode($user))
        ->call('confirmCode')
        ->assertHasNoErrors()
        ->assertRedirect(route('settings', ['tab' => 'security']))
        ->assertNotDispatched(IdentityConfirmationForm::event());

    expect(IdentityConfirmation::confirmed(ConfirmationMethod::TwoFactor))->toBeTrue();
});

test('a right two-factor code with a host tells the host and does not redirect', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = formTwoFactorUser();
    $this->actingAs($user);

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id'])
        ->set('code', formCurrentCode($user))
        ->call('confirmCode')
        ->assertDispatched(IdentityConfirmationForm::event(), host: 'host-component-id')
        ->assertNoRedirect();

    expect(IdentityConfirmation::confirmed(ConfirmationMethod::TwoFactor))->toBeTrue();
});

test('a wrong two-factor code shows an error, clears the field, and records nothing', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(formTwoFactorUser());

    Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id'])
        ->set('code', '000000')
        ->call('confirmCode')
        ->assertHasErrors(['code' => __('auth/confirm-identity.two_factor.wrong')])
        ->assertSet('code', '')
        ->assertNotDispatched(IdentityConfirmationForm::event())
        ->assertNoRedirect();

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a sixth wrong two-factor code in one minute shows a throttle error and clears the field', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = formTwoFactorUser();
    $this->actingAs($user);
    $component = Livewire::test(IdentityConfirmationForm::class, ['host' => 'host-component-id']);

    collect(range(1, 5))->each(fn () => $component->set('code', '000000')->call('confirmCode'));

    $component->set('code', formCurrentCode($user))
        ->call('confirmCode')
        ->assertHasErrors('code')
        ->assertSet('code', '')
        ->assertNotDispatched(IdentityConfirmationForm::event());

    expect($component->errors()->first('code'))->toStartWith(str(__('auth/confirm-identity.two_factor.throttled'))->before(':seconds')->value())
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('the form shows only the methods of its list that the person can use', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => ['two_factor', 'passkey', 'sso']])
        ->assertSee(FORM_SSO_LINK)
        ->assertDontSeeHtml(FORM_PASSWORD_BUTTON)
        ->assertDontSeeHtml(FORM_CODE_BUTTON)
        ->assertDontSee(__('auth/confirm-identity.separator'));
});

test('the form takes several method values split by commas', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['method' => 'two_factor,sso'])
        ->assertSet('methods', ['two_factor', 'sso'])
        ->assertSee(FORM_SSO_LINK)
        ->assertDontSeeHtml(FORM_PASSWORD_BUTTON);
});

test('the form tells a person who can use no listed method to enable two-factor authentication on the Security tab', function (): void {
    $this->enableFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => ['two_factor', 'passkey']])
        ->assertSee(__('auth/confirm-identity.none'))
        ->assertSee(__('auth/confirm-identity.two_factor.hint'))
        ->assertSeeHtml('href="'.route('settings', ['tab' => 'security']).'"')
        ->assertDontSeeHtml(FORM_PASSWORD_BUTTON);
});

test('the form shows no two-factor hint when the two-factor feature is off', function (): void {
    $this->disableFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => ['two_factor', 'passkey']])
        ->assertSee(__('auth/confirm-identity.none'))
        ->assertDontSee(__('auth/confirm-identity.two_factor.hint'));
});

test('the form shows no two-factor hint when the list does not hold the two-factor code', function (?array $methods): void {
    $this->enableFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => $methods])
        ->assertSee(__('auth/confirm-identity.none'))
        ->assertDontSee(__('auth/confirm-identity.two_factor.hint'));
})->with([
    'only the passkey' => [['passkey']],
    'an unusable method that is not listed in the config' => [['passkey', 'retired']],
]);

test('the form shows no two-factor hint when the person can use a method of the list', function (): void {
    $this->enableFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => ['two_factor', 'sso']])
        ->assertSee(FORM_SSO_LINK)
        ->assertDontSee(__('auth/confirm-identity.none'))
        ->assertDontSee(__('auth/confirm-identity.two_factor.hint'));
});

test('the form shows no two-factor hint without a list when the person can use no method', function (): void {
    $this->enableFeature(Feature::TwoFactorAuthentication);
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    $user = User::factory()->create();
    $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);
    $this->actingAs($user);

    Livewire::test(IdentityConfirmationForm::class)
        ->assertSee(__('auth/confirm-identity.none'))
        ->assertDontSee(__('auth/confirm-identity.two_factor.hint'));
});

test('the form leaves out method values that are not strings', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => [1, 'sso']])
        ->assertOk()
        ->assertSee(FORM_SSO_LINK)
        ->assertDontSeeHtml(FORM_PASSWORD_BUTTON);
});

test('the form shows no two-factor hint during an impersonation', function (): void {
    $this->enableFeature(Feature::TwoFactorAuthentication);
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');
    $this->actingAs(User::factory()->create());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => ['two_factor', 'passkey']])
        ->assertSee(__('auth/confirm-identity.none'))
        ->assertDontSee(__('auth/confirm-identity.two_factor.hint'));
});

test('the form shows the password with a switch to the two-factor code, and no divider between them', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(formTwoFactorUser());

    $component = Livewire::test(IdentityConfirmationForm::class, ['methods' => ['password', 'two_factor']]);
    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);

    $component->assertSeeInOrder([FORM_USE_CODE_BUTTON, FORM_PASSWORD_BUTTON, FORM_USE_PASSWORD_BUTTON, FORM_CODE_BUTTON], false)
        ->assertSeeHtml('aria-label="'.__('auth/confirm-identity.use_two_factor').'"')
        ->assertSeeHtml('aria-label="'.__('auth/confirm-identity.use_password').'"')
        ->assertDontSee(__('auth/confirm-identity.separator'));

    expect($document->querySelector('[x-ref="password"]')?->hasAttribute('x-cloak'))->toBeFalse()
        ->and($document->querySelector('[x-ref="code"]')?->hasAttribute('x-cloak'))->toBeTrue()
        ->and($document->querySelector('input[name="password"]')?->hasAttribute('autofocus'))->toBeTrue()
        ->and($document->querySelector('[x-ref="code"] [data-input-label] span[aria-hidden="true"]')?->textContent)->toBe('*')
        ->and($document->querySelector('[x-ref="code"] [data-flux-otp]')?->hasAttribute('required'))->toBeFalse();
});

test('the form puts one divider before each method after the password and the two-factor code', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(formTwoFactorUser());

    $component = Livewire::test(IdentityConfirmationForm::class)
        ->assertSeeInOrder([FORM_PASSWORD_BUTTON, FORM_CODE_BUTTON, __('auth/confirm-identity.separator'), FORM_SSO_LINK], false);

    expect(substr_count($component->html(), 'data-flux-separator'))->toBe(1);
});

test('the form puts no divider between the password and the two-factor code when the passkey and an app method follow', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = formTwoFactorUser();
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
    $this->actingAs($user);

    $component = Livewire::test(IdentityConfirmationForm::class)
        ->assertSeeInOrder([FORM_PASSWORD_BUTTON, FORM_CODE_BUTTON, 'data-flux-separator', FORM_PASSKEY_BUTTON, 'data-flux-separator', FORM_SSO_LINK], false);
    $html = $component->html();
    $betweenPasswordAndCode = str($html)->after(FORM_PASSWORD_BUTTON)->before(FORM_CODE_BUTTON);

    expect(substr_count($html, 'data-flux-separator'))->toBe(2)
        ->and($betweenPasswordAndCode->contains('data-flux-separator'))->toBeFalse();
});

test('the form shows no switch when the person can use only one of the password and the two-factor code', function (Closure $user, array $passwordUnless, ?array $methods, string $shown, string $hidden): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    config()->set('system.identity_confirmation.password_unless', $passwordUnless);
    $this->actingAs($user());

    Livewire::test(IdentityConfirmationForm::class, ['methods' => $methods])
        ->assertSeeHtml($shown)
        ->assertDontSeeHtml($hidden)
        ->assertDontSeeHtml(FORM_USE_CODE_BUTTON)
        ->assertDontSeeHtml(FORM_USE_PASSWORD_BUTTON);
})->with([
    'a person without two-factor authentication' => [fn (): User => User::factory()->create(), [], null, FORM_PASSWORD_BUTTON, FORM_CODE_BUTTON],
    'a password hidden by password_unless' => [fn (): User => formTwoFactorUser(), [ConfirmationMethod::TwoFactor], null, FORM_CODE_BUTTON, FORM_PASSWORD_BUTTON],
    'a list with only the password' => [fn (): User => formTwoFactorUser(), [], ['password'], FORM_PASSWORD_BUTTON, FORM_CODE_BUTTON],
    'a list with only the two-factor code' => [fn (): User => formTwoFactorUser(), [], ['two_factor'], FORM_CODE_BUTTON, FORM_PASSWORD_BUTTON],
    'a person with two-factor authentication and without a password' => [
        fn (): User => tap(formTwoFactorUser(), fn (User $user) => $user->setRawAttributes([...$user->getAttributes(), 'password' => null])),
        [],
        null,
        FORM_CODE_BUTTON,
        FORM_PASSWORD_BUTTON,
    ],
]);

test('a wrong two-factor code keeps the code field shown with its error', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(formTwoFactorUser());

    $component = Livewire::test(IdentityConfirmationForm::class)
        ->set('code', '000000')
        ->call('confirmCode')
        ->assertSee(__('auth/confirm-identity.two_factor.wrong'));
    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);

    expect($document->querySelector('[x-ref="code"]')?->hasAttribute('x-cloak'))->toBeFalse()
        ->and($document->querySelector('[x-ref="password"]')?->hasAttribute('x-cloak'))->toBeTrue();
});
