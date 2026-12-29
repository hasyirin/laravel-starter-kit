<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Actions\Settings\UpdateUserInformation;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;
use App\Livewire\Components\LanguageSwitch;
use App\Livewire\Components\Navigation\Style;
use App\Livewire\Layouts\App\Navigation;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
});

test('email verification screen can be rendered', function (): void {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    $response->assertOk();
});

test('unverified users are redirected to the email verification prompt', function (): void {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(signedInPage());

    $response->assertRedirect(route('verification.notice'));
});

test('email can be verified', function (): void {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route(Area::App->homeRoute()).'?verified=1');
});

test('email is not verified with invalid hash', function (): void {
    $user = User::factory()->unverified()->create();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this->actingAs($user)->get($verificationUrl);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a verification link does not verify an email that changed while the link was opening', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'old@example.com']);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    UpdateUserInformation::make()->execute(User::query()->findOrFail($user->id), $user->name, 'new@example.com', $user->phone);

    $this->actingAs($user)->get($verificationUrl);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('already verified user visiting verification link is redirected without firing event again', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect(route(Area::App->homeRoute()).'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertNotDispatched(Verified::class);
});

test('the email verification page opens in the app layout with the user menu, the settings link and the language switch', function (): void {
    config(['system.languages' => ['en' => 'English', 'ms' => 'Bahasa Melayu']]);
    $this->actingAs(User::factory()->unverified()->create());

    $response = $this->get(route('verification.notice'));

    $response->assertOk()
        ->assertSeeLivewire(LanguageSwitch::class)
        ->assertSeeLivewire(Navigation::class);

    $document = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    $userMenu = $document->querySelector('[data-test="user-menu-button"]')?->closest('[data-flux-dropdown]');
    expect($userMenu?->querySelector('[data-flux-menu] a[href="'.route('settings').'"]'))->not->toBeNull();

    $change = collect($document->querySelectorAll('[data-flux-main] a[href="'.route('settings').'"]'))
        ->first(fn (Element $link): bool => trim($link->textContent) === __('auth/verify-email.change'));
    expect($change)->not->toBeNull();

    $headings = collect($document->querySelectorAll('h1'))->map(fn (Element $heading): string => trim($heading->textContent));
    expect($headings->all())->toBe([__('auth/verify-email.title')]);
});

test('the email verification page shows the address that the link went to, escaped', function (): void {
    $this->actingAs(User::factory()->unverified()->create(['email' => "o'brien+<b>@example.com"]));

    $response = $this->get(route('verification.notice'));

    $response->assertOk()
        ->assertSee(__('auth/verify-email.description', ['email' => "o'brien+<b>@example.com"]))
        ->assertDontSeeHtml('+<b>@');
});

test('the email verification page shows the home item of the app navigation as disabled', function (Style $style, string $bar, string $item): void {
    config(['system.navigation.app' => $style]);
    $this->actingAs(User::factory()->unverified()->create());

    $response = $this->get(route('verification.notice'));

    $document = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    expect($document->querySelector("{$bar} {$item}[href=\"".route(Area::App->homeRoute()).'"]'))->toBeNull()
        ->and($document->querySelector("{$bar} button{$item}[disabled]"))->not->toBeNull();
})->with([
    'in the sidebar' => [Style::Sidebar, 'ui-sidebar[collapsible="true"]', '[data-flux-sidebar-item]'],
    'in the top bar' => [Style::Topbar, '[data-flux-header]', '[data-flux-navbar-items]'],
]);

test('the app navigation links the home item for a user with a verified email', function (Style $style, string $item): void {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(Navigation::class, ['style' => $style]);

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    expect($document->querySelector("a{$item}[href=\"".route(Area::App->homeRoute()).'"]:not([disabled])'))->not->toBeNull();
})->with([
    'in the sidebar' => [Style::Sidebar, '[data-flux-sidebar-item]'],
    'in the top bar' => [Style::Topbar, '[data-flux-navbar-items]'],
]);

test('a user with an unverified email can open the settings page', function (): void {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('settings'))->assertOk();
});
