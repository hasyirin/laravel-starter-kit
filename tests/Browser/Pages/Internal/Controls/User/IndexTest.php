<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.password_unless', []);
});

test('Impersonate opens its dialog, and a confirmation by password in the identity dialog starts the impersonation with no second click', function (): void {
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.impersonate');
    User::factory()->create(['name' => 'Aminah Binti Ali']);
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.index', absolute: false));

    $page->click('.fi-ta-row:has-text("Aminah Binti Ali") .fi-ta-actions .fi-dropdown-trigger button');

    $result = $page->script(browserScript(<<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'Impersonate' && item.checkVisibility());
        const submit = () => document.querySelector('form[wire\\:submit="impersonate"] [type="submit"]');

        if (! await until(item)) {
            return 'no Impersonate item';
        }

        item().click();

        if (! await until(() => submit()?.checkVisibility() === true)) {
            return 'the impersonate dialog did not open';
        }

        submit().click();

        return await until(() => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] [name="password"]')?.checkVisibility() === true) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    $page->type('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'password')
        ->click('[wire\:name="auth.identity-confirmation-modal"] [data-test="confirm-password-button"]');

    expect($page->script(browserScript("return await until(() => ! location.pathname.startsWith('/internal/controls/users') && document.querySelector('[data-test=\"user-menu-impersonator\"]'));")))->toBeTrue();

    $page->assertSeeIn('[data-test="user-menu-impersonator"]', $actor->name)
        ->assertSeeIn('[data-test="user-menu-button"]', 'Aminah Binti Ali')
        ->assertNoJavaScriptErrors();
});

test('Impersonate continues after a confirmation outside the app and starts the impersonation with no second click', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    SsoConfirmationMethod::registerRoute();
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.impersonate');
    User::factory()->create(['name' => 'Aminah Binti Ali']);
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.index', absolute: false));

    $page->click('.fi-ta-row:has-text("Aminah Binti Ali") .fi-ta-actions .fi-dropdown-trigger button');

    $result = $page->script(browserScript(<<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'Impersonate' && item.checkVisibility());
        const submit = () => document.querySelector('form[wire\\:submit="impersonate"] [type="submit"]');

        if (! await until(item)) {
            return 'no Impersonate item';
        }

        item().click();

        if (! await until(() => submit()?.checkVisibility() === true)) {
            return 'the impersonate dialog did not open';
        }

        submit().click();

        return await until(() => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] [data-test="confirm-sso-button"]')?.checkVisibility() === true) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    $page->click('[wire\:name="auth.identity-confirmation-modal"] [data-test="confirm-sso-button"]');

    expect($page->script(browserScript("return await until(() => ! location.pathname.startsWith('/internal/controls/users') && document.querySelector('[data-test=\"user-menu-impersonator\"]'));")))->toBeTrue();

    $page->assertSeeIn('[data-test="user-menu-impersonator"]', $actor->name)
        ->assertSeeIn('[data-test="user-menu-button"]', 'Aminah Binti Ali')
        ->assertNoJavaScriptErrors();
});
