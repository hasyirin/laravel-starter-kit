<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Livewire\Components\Navigation\Item;
use App\Livewire\Components\Navigation\Spacer;
use App\Livewire\Components\Navigation\Style;
use Dom\HTMLDocument;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\GatedNavigation;
use Tests\Fixtures\Livewire\StubNavigation;

test('a navigation hides the entries the user may not see', function (): void {
    $component = Livewire::test(StubNavigation::class, ['entries' => [
        Item::make(label: 'Sales'),
        Item::make(label: 'Payroll', accessible: false),
    ]]);

    $component->assertSee('Sales')->assertDontSee('Payroll');
});

test('a navigation puts a spacer between two sections the user may see', function (): void {
    $component = Livewire::test(StubNavigation::class, ['entries' => [
        Item::make(label: 'Sales'),
        Spacer::make(),
        Item::make(label: 'System'),
    ]]);

    $component->assertSeeInOrder(['Sales', 'data-flux-sidebar-spacer', 'System'], false);
});

test('a navigation shows no spacer next to a section the user may not see', function (array $entries, int $spacers): void {
    $component = Livewire::test(StubNavigation::class, ['entries' => $entries]);

    expect(substr_count($component->html(), 'data-flux-sidebar-spacer'))->toBe($spacers);
})->with([
    'hidden section before it' => [fn (): array => [Item::make(label: 'Sales', accessible: false), Spacer::make(), Item::make(label: 'System')], 0],
    'hidden section after it' => [fn (): array => [Item::make(label: 'Sales'), Spacer::make(), Item::make(label: 'System', accessible: false)], 0],
    'hidden section between two spacers' => [fn (): array => [Item::make(label: 'Sales'), Spacer::make(), Item::make(label: 'Payroll', accessible: false), Spacer::make(), Item::make(label: 'System')], 1],
]);

test('a navigation in the top bar style shows its sections in a navbar with a spacer between them', function (): void {
    $component = Livewire::test(StubNavigation::class, ['style' => Style::Topbar, 'entries' => [
        Item::make(label: 'Sales'),
        Spacer::make(),
        Item::make(label: 'System'),
    ]]);

    $component->assertSeeInOrder(['data-flux-navbar', 'Sales', 'data-flux-spacer', 'System'], false)
        ->assertDontSeeHtml('data-flux-sidebar');
});

test('a navigation disables a gated item for a user with an unverified email', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
    $this->actingAs(User::factory()->unverified()->create());

    $component = Livewire::test(GatedNavigation::class);

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    expect($document->querySelector('button[data-flux-sidebar-item][disabled]'))->not->toBeNull()
        ->and($document->querySelector('[href="https://example.com/reports"]'))->toBeNull();
});

test('a navigation disables a gated item for a user with an unverified phone number', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $component = Livewire::test(GatedNavigation::class);

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    expect($document->querySelector('button[data-flux-sidebar-item][disabled]'))->not->toBeNull()
        ->and($document->querySelector('[href="https://example.com/reports"]'))->toBeNull();
});

test('a navigation keeps a gated item enabled for a verified user', function (): void {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(GatedNavigation::class);

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    expect($document->querySelector('a[data-flux-sidebar-item][href="https://example.com/reports"]:not([disabled])'))->not->toBeNull();
});

test('a navigation keeps a gated item enabled for a holder of bypass-authorization', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->unverified()->unverifiedPhone()->create();
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));
    $this->actingAs($user);

    $component = Livewire::test(GatedNavigation::class);

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    expect($document->querySelector('a[data-flux-sidebar-item][href="https://example.com/reports"]:not([disabled])'))->not->toBeNull();
});

test('a navigation keeps a gated item enabled when the verification feature is off', function (Feature $feature, string $state): void {
    $this->disableFeature($feature);
    $this->actingAs(User::factory()->{$state}()->create());

    $component = Livewire::test(GatedNavigation::class);

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    expect($document->querySelector('a[data-flux-sidebar-item][href="https://example.com/reports"]:not([disabled])'))->not->toBeNull();
})->with([
    'email verification' => [Feature::EmailVerification, 'unverified'],
    'phone verification' => [Feature::PhoneVerification, 'unverifiedPhone'],
]);
