<?php

declare(strict_types=1);

use App\Domain\User\Models\User;

test('a click on Delete account asks for identity confirmation, and the dialog then deletes the account and signs the user out', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $page = visit(route('settings', ['tab' => 'account'], absolute: false));

    $page->click('[wire\:click="show"]');

    expect($page->script(browserScript("return await until(() => location.pathname === '/user/confirm-password');")))->toBeTrue();

    $page->type('[name="password"]', 'password')
        ->click('[data-test="confirm-password-button"]');

    expect($page->script(browserScript("return await until(() => location.pathname === '/settings' && location.search === '?tab=account' && document.querySelector('[wire\\\\:click=\"show\"]'));")))->toBeTrue();

    $page->click('[wire\:click="show"]');

    expect($page->script(browserScript("return await until(() => document.querySelector('form[wire\\\\:submit=\"delete\"]')?.checkVisibility() === true);")))->toBeTrue();

    $page->click('form[wire\:submit="delete"] [type="submit"]');

    expect($page->script(browserScript("return await until(() => location.pathname === '/');")))->toBeTrue();

    $page->assertSee('Log in')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()?->trashed())->toBeTrue();
});
