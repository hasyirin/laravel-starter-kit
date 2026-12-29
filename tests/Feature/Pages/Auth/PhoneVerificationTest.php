<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\Shared\Sms\Contracts\SmsGateway;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\PhoneVerificationCodeSms;
use App\Domain\User\Support\Impersonation;
use App\Http\Enums\Area;
use App\Livewire\Auth\VerifyPhone;
use App\Livewire\Components\LanguageSwitch;
use App\Livewire\Components\Navigation\Style;
use App\Livewire\Layouts\App\Navigation;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['system.sms.calling_codes' => ['+60']]);
    $this->skipUnlessFeature(Feature::PhoneVerification);
});

test('the phone verification page opens for a user with an unverified phone number', function (): void {
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $this->get(route('phone-verification.notice'))->assertOk()->assertSeeLivewire(VerifyPhone::class);
});

test('the phone verification page needs a verified email first', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    $this->actingAs(User::factory()->unverified()->unverifiedPhone()->create());

    $this->get(route('phone-verification.notice'))->assertRedirect(route('verification.notice'));
});

test('opening the page sends a code', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create(['phone' => '+60123456789']));

    Livewire::test(VerifyPhone::class)->assertSee('+60123456789');

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 1);
});

test('opening the page again sends no code while the last one is unused', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());

    Livewire::test(VerifyPhone::class);
    $this->travel(5)->minutes();
    Livewire::test(VerifyPhone::class);

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 1);
});

test('opening the page sends a new code once the last one expired', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());

    Livewire::test(VerifyPhone::class);
    $this->travel(10)->minutes();
    Livewire::test(VerifyPhone::class);

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 2);
});

test('opening the page sends no code during impersonation', function (): void {
    Notification::fake();
    $this->actingAs(User::factory()->unverifiedPhone()->create());
    Impersonation::begin(User::factory()->create(), '/');

    Livewire::test(VerifyPhone::class);

    Notification::assertNothingSent();
});

test('the resend button sends a new code', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());
    $component = Livewire::test(VerifyPhone::class);
    $this->travel(60)->seconds();

    $component->call('send')->assertSee(__('auth/verify-phone.sent'));

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 2);
});

test('resending too soon says when to try again', function (): void {
    $this->freezeTime();
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());

    Livewire::test(VerifyPhone::class)->call('send')->assertSee('Too many codes. Try again in 1 minute.');

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 1);
});

test('a failed sms goes to the log, and the page asks the user to try again later', function (): void {
    Exceptions::fake();
    $this->mock(SmsGateway::class)->expects('send')->andThrow(new RuntimeException('The provider refused the SMS.'));
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    Livewire::test(VerifyPhone::class)->assertSee('We could not send the code. Try again later.');

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The provider refused the SMS.');
});

test('opening the page again after a failed sms sends a code', function (): void {
    Exceptions::fake();
    $this->mock(SmsGateway::class)->expects('send')->andThrow(new RuntimeException('The provider refused the SMS.'));
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());
    Livewire::test(VerifyPhone::class);
    $this->travel(60)->seconds();
    Notification::fake();

    Livewire::test(VerifyPhone::class);

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 1);
});

test('the right code verifies the phone number and leaves the page', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());
    $component = Livewire::test(VerifyPhone::class);
    $code = Notification::sent($user, PhoneVerificationCodeSms::class)->first()->code;

    $component->set('code', $code)->call('confirm')->assertRedirect(route(Area::App->homeRoute()));

    expect($user->fresh()->hasVerifiedPhone())->toBeTrue();
});

test('a wrong code shows an error', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());
    $component = Livewire::test(VerifyPhone::class);
    $code = Notification::sent($user, PhoneVerificationCodeSms::class)->first()->code;

    $component->set('code', wrongSmsCode($code))->call('confirm')->assertHasErrors(['code' => 'The code is wrong or has expired.']);

    expect($user->fresh()->hasVerifiedPhone())->toBeFalse();
});

test('a verified phone number leaves the page at once', function (): void {
    Notification::fake();
    $this->actingAs(User::factory()->create());

    Livewire::test(VerifyPhone::class)->assertRedirect(route(Area::App->homeRoute()));

    Notification::assertNothingSent();
});

test('a user without a phone number is told to add one', function (): void {
    Notification::fake();
    $this->actingAs(User::factory()->withoutPhone()->create());

    Livewire::test(VerifyPhone::class)
        ->assertSee(__('auth/verify-phone.no_phone'))
        ->assertSeeHtml('href="'.route('settings').'"');

    Notification::assertNothingSent();
});

test('a number outside the calling codes gets no code', function (): void {
    Notification::fake();
    $this->actingAs(User::factory()->unverifiedPhone()->create(['phone' => '+6591234567']));

    Livewire::test(VerifyPhone::class)->assertSee(__('auth/verify-phone.not_covered', ['phone' => '+6591234567']));

    Notification::assertNothingSent();
});

test('a holder of bypass-authorization can still verify a phone number', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->unverifiedPhone()->create();
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));
    $this->actingAs($user);

    Livewire::test(VerifyPhone::class)->assertSee(__('auth/verify-phone.submit'));

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 1);
});

test('the phone verification page opens in the app layout with the user menu, the settings link and the language switch', function (): void {
    config(['system.languages' => ['en' => 'English', 'ms' => 'Bahasa Melayu']]);
    Notification::fake();
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $response = $this->get(route('phone-verification.notice'));

    $response->assertOk()
        ->assertSeeLivewire(LanguageSwitch::class)
        ->assertSeeLivewire(Navigation::class);

    $document = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    $userMenu = $document->querySelector('[data-test="user-menu-button"]')?->closest('[data-flux-dropdown]');
    expect($userMenu?->querySelector('[data-flux-menu] a[href="'.route('settings').'"]'))->not->toBeNull();

    $headings = collect($document->querySelectorAll('h1'))->map(fn (Element $heading): string => trim($heading->textContent));
    expect($headings->all())->toBe([__('auth/verify-phone.title')]);
});

test('the phone verification page shows the home item of the app navigation as disabled', function (Style $style, string $bar, string $item): void {
    config(['system.navigation.app' => $style]);
    Notification::fake();
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $response = $this->get(route('phone-verification.notice'));

    $document = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    expect($document->querySelector("{$bar} {$item}[href=\"".route(Area::App->homeRoute()).'"]'))->toBeNull()
        ->and($document->querySelector("{$bar} button{$item}[disabled]"))->not->toBeNull();
})->with([
    'in the sidebar' => [Style::Sidebar, 'ui-sidebar[collapsible="true"]', '[data-flux-sidebar-item]'],
    'in the top bar' => [Style::Topbar, '[data-flux-header]', '[data-flux-navbar-items]'],
]);

test('the resend button works through an update of the page', function (): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->unverifiedPhone()->create());
    $page = $this->get(route('phone-verification.notice'));
    $this->travel(60)->seconds();

    callLivewireAction($page, 'auth.verify-phone', 'send')->assertOk()->assertSee(__('auth/verify-phone.sent'));

    Notification::assertSentToTimes($user, PhoneVerificationCodeSms::class, 2);
});
