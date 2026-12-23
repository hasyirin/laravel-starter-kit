<?php

declare(strict_types=1);

use Illuminate\Support\Js;

test('the passkey button draws a divider with its text by default', function (string $blade): void {
    $this->blade($blade)->assertSee(__('user/passkeys.verify.separator'));
})->with([
    'wide' => ['<x-passkey-verify />'],
    'compact' => ['<x-passkey-verify compact />'],
]);

test('the passkey button draws no divider when separator is false', function (string $blade): void {
    $this->blade($blade)
        ->assertDontSee(__('user/passkeys.verify.separator'))
        ->assertDontSee('border-t', false)
        ->assertDontSee('data-flux-separator', false)
        ->assertSee(__('user/passkeys.verify.button'));
})->with([
    'wide' => ['<x-passkey-verify :separator="false" />'],
    'compact' => ['<x-passkey-verify compact :separator="false" />'],
]);

test('the passkey button passes the login routes and no event', function (): void {
    $routes = '{ options: '.Js::from(route('passkey.login-options')).', submit: '.Js::from(route('passkey.login')).' }';

    $this->blade('<x-passkey-verify />')
        ->assertSee("x-data=\"passkeyVerify({$routes}, null)\"", false);
});

test('the passkey button passes the event that it has', function (): void {
    $this->blade('<x-passkey-verify event="passkey-checked" />')
        ->assertSee(", 'passkey-checked')\"", false);
});
