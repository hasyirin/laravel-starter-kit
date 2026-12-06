<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\PhoneVerificationCodeSms;
use App\Http\Enums\Area;
use App\Livewire\Auth\VerifyPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['system.sms.calling_codes' => ['+60']]);
    $this->seed(PermissionSeeder::class);
});

dataset('highest areas', [
    'a public user to the app home page' => [Area::App],
    'staff to the internal dashboard' => [Area::Internal],
    'a system administrator to the system dashboard' => [Area::System],
]);

dataset('steps', [
    'after they sign in' => [fn (Area $area, string $home): TestResponse|Testable => afterSignIn($area)->assertRedirect($home)],
    'after they verify their email address' => [fn (Area $area, string $home): TestResponse|Testable => afterEmailVerificationLink($area)->assertRedirect($home.'?verified=1')],
    'from the email verification page when their email address is verified' => [fn (Area $area, string $home): TestResponse|Testable => afterEmailVerificationNotice($area)->assertRedirect($home)],
    'when they ask for a new verification link and their email address is verified' => [fn (Area $area, string $home): TestResponse|Testable => afterEmailVerificationResend($area)->assertRedirect($home)],
    'after they confirm their password' => [fn (Area $area, string $home): TestResponse|Testable => afterPasswordConfirmation($area)->assertRedirect($home)],
    'after they confirm their password by passkey' => [fn (Area $area, string $home): TestResponse|Testable => afterPasskeyConfirmation($area)->assertRedirect($home)],
    'from the phone verification page when their phone number is verified' => [fn (Area $area, string $home): TestResponse|Testable => afterPhoneVerificationPage($area)->assertRedirect($home)],
    'after they verify their phone number' => [fn (Area $area, string $home): TestResponse|Testable => afterPhoneCode($area)->assertRedirect($home)],
    'from the login page when they are signed in' => [fn (Area $area, string $home): TestResponse|Testable => afterLoginPage($area)->assertRedirect($home)],
    'through the link on the welcome page' => [fn (Area $area, string $home): TestResponse|Testable => welcomePageLink($area)->assertSeeHtml('href="'.$home.'"')],
]);

dataset('steps that keep the intended page', [
    'sign-in' => [fn (): TestResponse => afterSignIn(Area::Internal)],
    'registration' => [fn (): TestResponse => afterRegistration()],
    'the email verification link' => [fn (): TestResponse => afterEmailVerificationLink(Area::Internal)],
    'the email verification page' => [fn (): TestResponse => afterEmailVerificationNotice(Area::Internal)],
    'a new verification link' => [fn (): TestResponse => afterEmailVerificationResend(Area::Internal)],
    'password confirmation' => [fn (): TestResponse => afterPasswordConfirmation(Area::Internal)],
    'password confirmation by passkey' => [fn (): TestResponse => afterPasskeyConfirmation(Area::Internal)],
    'the phone verification page' => [fn (): Testable => afterPhoneVerificationPage(Area::Internal)],
    'phone verification' => [fn (): Testable => afterPhoneCode(Area::Internal)],
]);

function userWithHighestArea(Area $area, ?User $user = null): User
{
    $user ??= User::factory()->create();

    $permission = match ($area) {
        Area::System => config()->string('system.permissions.system.access'),
        Area::Internal => config()->string('system.permissions.internal.access'),
        Area::Guest, Area::App => null,
    };

    if ($permission !== null) {
        grantPermissions($user, $permission);
    }

    return $user;
}

function afterSignIn(Area $area): TestResponse
{
    $user = userWithHighestArea($area);

    return signInThroughForm($user);
}

function afterEmailVerificationLink(Area $area): TestResponse
{
    test()->skipUnlessFeature(Feature::EmailVerification);
    $user = userWithHighestArea($area, User::factory()->unverified()->create());

    $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

    return test()->actingAs($user)->get($link);
}

function afterEmailVerificationNotice(Area $area): TestResponse
{
    test()->skipUnlessFeature(Feature::EmailVerification);

    return test()->actingAs(userWithHighestArea($area))->get(route('verification.notice'));
}

function afterEmailVerificationResend(Area $area): TestResponse
{
    test()->skipUnlessFeature(Feature::EmailVerification);

    return test()->actingAs(userWithHighestArea($area))->post(route('verification.send'));
}

function afterPasswordConfirmation(Area $area): TestResponse
{
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);

    return test()->actingAs(userWithHighestArea($area))->post(route('password.confirm.store'), ['password' => 'password']);
}

function afterPasskeyConfirmation(Area $area, bool $json = false): TestResponse
{
    test()->skipUnlessFeature(Feature::Passkeys);
    test()->actingAs(userWithHighestArea($area));

    $request = Request::create(route('passkey.confirm'), 'POST', server: $json ? ['HTTP_ACCEPT' => 'application/json'] : []);

    return TestResponse::fromBaseResponse(resolve(PasskeyConfirmationResponse::class)->toResponse($request));
}

function afterPhoneVerificationPage(Area $area): Testable
{
    test()->skipUnlessFeature(Feature::PhoneVerification);
    test()->actingAs(userWithHighestArea($area));

    return Livewire::test(VerifyPhone::class);
}

function afterPhoneCode(Area $area): Testable
{
    test()->skipUnlessFeature(Feature::PhoneVerification);
    Notification::fake();
    $user = userWithHighestArea($area, User::factory()->unverifiedPhone()->create());
    test()->actingAs($user);
    $component = Livewire::test(VerifyPhone::class);
    $code = Notification::sent($user, PhoneVerificationCodeSms::class)->first()->code;

    return $component->set('code', $code)->call('confirm');
}

function afterLoginPage(Area $area): TestResponse
{
    return test()->actingAs(userWithHighestArea($area))->get(route('login'));
}

function welcomePageLink(Area $area): TestResponse
{
    return test()->actingAs(userWithHighestArea($area))->get(route('home'));
}

function afterRegistration(): TestResponse
{
    test()->enableFeature(Feature::Registration);

    return test()->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'phone' => '+60123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);
}

test('users go to the home page of their highest area', function (Closure $step, Area $area): void {
    $step($area, route($area->homeRoute()));
})->with('steps')->with('highest areas');

test('a public user goes to the home page that system.app_home_route names', function (Closure $step): void {
    config(['system.app_home_route' => 'settings']);

    $step(Area::App, route('settings'));
})->with('steps');

test('a new user goes to the app home page after registration', function (): void {
    afterRegistration()->assertRedirect(route(Area::App->homeRoute()));
});

test('a new user goes to the home page that system.app_home_route names after registration', function (): void {
    config(['system.app_home_route' => 'settings']);

    afterRegistration()->assertRedirect(route('settings'));
});

test('a page that the user wanted to open comes before the home page', function (Closure $step): void {
    $this->withSession(['url.intended' => route('settings')]);

    $step()->assertRedirect(route('settings'));
})->with('steps that keep the intended page');

test('registration answers a JSON request with 201 and no redirect', function (): void {
    $this->withHeader('Accept', 'application/json');

    afterRegistration()->assertCreated()->assertContent('""');
});

test('the email verification link answers a JSON request with 204 and no redirect', function (): void {
    $this->withHeader('Accept', 'application/json');

    afterEmailVerificationLink(Area::App)->assertNoContent();
});

test('password confirmation answers a JSON request with 201 and no redirect', function (): void {
    $this->withHeader('Accept', 'application/json');

    afterPasswordConfirmation(Area::App)->assertCreated()->assertContent('""');
});

test('password confirmation by passkey answers a JSON request with the home page URL', function (): void {
    afterPasskeyConfirmation(Area::Internal, json: true)->assertOk()->assertExactJson(['redirect' => route(Area::Internal->homeRoute())]);
});

test('password confirmation by passkey answers a JSON request with the page that the user wanted to open', function (): void {
    $this->withSession(['url.intended' => route('settings')]);

    afterPasskeyConfirmation(Area::Internal, json: true)->assertOk()->assertExactJson(['redirect' => route('settings')]);
});
