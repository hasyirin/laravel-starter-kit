<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserSession;
use App\Livewire\DataTables\Settings\SessionDataTable;
use App\Livewire\DataTables\Settings\SignInLogDataTable;
use App\Livewire\Settings\Security;
use App\Livewire\Settings\TwoFactor\RecoveryCodes;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    $this->configureFeature(Feature::TwoFactorAuthentication, [
        'confirm' => true,
        'confirmPassword' => true,
    ]);
    $this->configureFeature(Feature::Passkeys, [
        'confirmPassword' => true,
    ]);
});

test('security settings page can be rendered', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->skipUnlessFeature(Feature::Passkeys);

    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('settings', ['tab' => 'security']));

    $response->assertOk();

    $response->assertSee('Passkeys');
    $response->assertSee('No passkeys yet');
    $response->assertSee('Two-factor authentication');
    $response->assertSee('Enable 2FA');
});

test('security settings page requires identity confirmation when enabled', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('settings', ['tab' => 'security']));

    $response->assertRedirect(route('password.confirm'));
});

test('without a recent identity confirmation the security component redirects and leaves an unconfirmed two factor setup alone', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => null,
    ])->save();
    $this->actingAs($user);

    $component = Livewire::test(Security::class);

    $component->assertStatus(302)->assertHeader('Location', route('password.confirm'));
    expect($user->refresh()->two_factor_secret)->not->toBeNull();
});

test('security settings page renders without two factor when feature is disabled', function (): void {
    $this->disableFeature(Feature::TwoFactorAuthentication, Feature::Passkeys);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('settings', ['tab' => 'security']))
        ->assertOk()
        ->assertSee('Update password')
        ->assertDontSee('Manage your passkeys for passwordless sign-in')
        ->assertDontSee('No passkeys yet')
        ->assertDontSee('Two-factor authentication');
});

test('the security page lists the passkeys of the user', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);

    $user = User::factory()->create();
    $user->passkeys()->create([
        'name' => 'Work laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('settings', ['tab' => 'security']))
        ->assertOk()
        ->assertSee('Work laptop')
        ->assertDontSee('No passkeys yet');
});

test('the security page lists the recent sign-ins of the user', function (): void {
    $user = User::factory()->create();
    SignInEntry::factory()->forUser($user)->create(['ip_address' => '192.0.2.44']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('settings', ['tab' => 'security']))
        ->assertOk()
        ->assertSeeLivewire(SignInLogDataTable::class)
        ->assertSee(__('user/settings.sign_in_log.heading'))
        ->assertSee('192.0.2.44');
});

test('the security page lists the sessions of the user', function (): void {
    $user = User::factory()->create();
    UserSession::factory()->forUser($user)->create(['ip_address' => '192.0.2.45']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('settings', ['tab' => 'security']))
        ->assertOk()
        ->assertSeeLivewire(SessionDataTable::class)
        ->assertSee(__('user/sessions.heading'))
        ->assertSee('192.0.2.45');
});

test('two factor authentication disabled when confirmation abandoned between requests', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $component = Livewire::test(Security::class);

    $component->assertSet('twoFactorEnabled', false);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
    ]);
});

test('password can be updated', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $response = Livewire::test(Security::class)
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $response = Livewire::test(Security::class)
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasErrors(['current_password']);
});

test('the session that changes the password stays signed in', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);
    $page = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('settings', ['tab' => 'security']));

    callLivewireAction($page, 'settings.security', 'updatePassword', updates: [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
});

test('an open security page asks for identity confirmation again after the confirmation expires', function (string $method): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $user->forceFill(['two_factor_secret' => encrypt('test-secret'), 'two_factor_recovery_codes' => encrypt(json_encode(['code1'])), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $component = Livewire::test(Security::class);
    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    $component->call($method)->assertRedirect(route('password.confirm'));

    expect($user->refresh()->two_factor_secret)->not->toBeNull();
})->with(['disable', 'enable']);

test('a recent identity confirmation lets the security page disable two factor', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $user->forceFill(['two_factor_secret' => encrypt('test-secret'), 'two_factor_recovery_codes' => encrypt(json_encode(['code1'])), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(Security::class)->call('disable')->assertNoRedirect();

    expect($user->refresh()->two_factor_secret)->toBeNull();
});

test('enabling two factor shows the setup for a new secret', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $component = Livewire::test(Security::class)->call('enable');

    $component
        ->assertHasNoErrors()
        ->assertSet('showingSetupModal', true)
        ->assertSet('manualSetupKey', decrypt($user->refresh()->two_factor_secret))
        ->assertNotSet('qrCodeSvg', '')
        ->assertSet('twoFactorEnabled', false);
});

test('a valid code turns two factor on', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $component = Livewire::test(Security::class)->call('enable');
    $code = resolve(Google2FA::class)->getCurrentOtp(decrypt($user->refresh()->two_factor_secret));

    $component->set('code', $code)->call('confirmTwoFactor');

    $component
        ->assertHasNoErrors()
        ->assertSet('showingSetupModal', false)
        ->assertSet('twoFactorEnabled', true);
    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('a code that does not match the secret leaves two factor off', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $component = Livewire::test(Security::class)->call('enable');

    $component->set('code', 'abcdef')->call('confirmTwoFactor');

    $component
        ->assertHasErrors(['code' => 'The provided two factor authentication code was invalid.'])
        ->assertSet('twoFactorEnabled', false);
    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('confirming two factor asks for identity confirmation again after the confirmation expires', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $component = Livewire::test(Security::class)->call('enable');
    $code = resolve(Google2FA::class)->getCurrentOtp(decrypt($user->refresh()->two_factor_secret));
    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    $component->set('code', $code)->call('confirmTwoFactor');

    $component->assertRedirect(route('password.confirm'));
    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('regenerating recovery codes replaces the old codes', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->withTwoFactor()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $component = Livewire::test(RecoveryCodes::class)->call('regenerate');

    $component->assertSet('recoveryCodes', $user->refresh()->recoveryCodes());

    expect($user->recoveryCodes())->not->toContain('recovery-code-1');
});

test('regenerating recovery codes asks for identity confirmation again after the confirmation expires', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $user = User::factory()->withTwoFactor()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);

    $component = Livewire::test(RecoveryCodes::class)->call('regenerate');

    $component->assertRedirect(route('password.confirm'));

    expect($user->refresh()->recoveryCodes())->toBe(['recovery-code-1']);
});

test('a user with an unverified email goes to the verification page instead of the recovery codes', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->skipUnlessFeature(Feature::EmailVerification);

    $this->actingAs(User::factory()->unverified()->withTwoFactor()->create());

    Livewire::test(RecoveryCodes::class)
        ->assertStatus(302)
        ->assertHeader('Location', route('verification.notice'));
});
