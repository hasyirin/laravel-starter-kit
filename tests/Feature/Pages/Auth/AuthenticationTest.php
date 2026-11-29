<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;

test('login screen can be rendered', function (): void {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('the login screen has no remember me checkbox', function (): void {
    $this->get(route('login'))->assertOk()->assertDontSee('name="remember"', false);
});

test('the login screen shows the passkey button when passkeys are on', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);

    $this->get(route('login'))->assertOk()
        ->assertSee('aria-label="'.__('user/passkeys.verify.button').'"', false);
});

test('the login screen opens without the passkey button when passkeys are off', function (): void {
    $this->disableFeature(Feature::Passkeys);

    $this->get(route('login'))->assertOk()->assertDontSee(__('user/passkeys.verify.button'));
});

test('a guest can open the login screen more than five times a minute, because the limit of the guest forms skips it', function (): void {
    foreach (range(1, 6) as $attempt) {
        $this->get(route('login'))->assertOk();
    }
});

test('users can authenticate using the login screen', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route(Area::App->homeRoute()));

    $this->assertAuthenticated();
});

test('users go to the highest area they can open after login', function (array $permissions, Area $area): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, ...$permissions);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route($area->homeRoute()));
})->with([
    'with internal and system access' => [['internal.access', 'system.access'], Area::System],
    'with system access only' => [['system.access'], Area::System],
    'with internal access only' => [['internal.access'], Area::Internal],
]);

test('users go to the page they asked for before login', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->get(route('settings'));

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('settings'));
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});

test('users with two factor enabled are redirected to two factor challenge', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $this->configureFeature(Feature::TwoFactorAuthentication, [
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('users can logout', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});
