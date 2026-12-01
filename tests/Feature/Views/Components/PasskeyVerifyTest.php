<?php

declare(strict_types=1);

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

test('the passkey button opens the next page without an event', function (): void {
    $this->blade('<x-passkey-verify />')
        ->assertSee('const event = null;', false)
        ->assertSee('Livewire.navigate(response.redirect)', false);
});

test('the passkey button with an event sends that event after the passkey check', function (): void {
    $this->blade('<x-passkey-verify event="passkey-checked" />')
        ->assertSee("const event = 'passkey-checked';", false)
        ->assertSee('this.$dispatch(event)', false);
});
