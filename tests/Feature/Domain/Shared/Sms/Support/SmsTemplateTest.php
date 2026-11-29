<?php

declare(strict_types=1);

use App\Domain\Shared\Sms\Support\SmsTemplate;

test('a template key outside an sms group is refused', function (string $key): void {
    expect(fn (): SmsTemplate => new SmsTemplate($key))
        ->toThrow(LogicException::class, "The key {$key} is not an SMS template. Give a key of the shape <file>.sms.<name>.");
})->with(['user/phone.code_invalid', 'user/phone.sms', 'sms.verification', 'user/phone.other.sms.verification']);

test('a template key in an sms group is accepted, also when its file is in a folder', function (): void {
    $template = new SmsTemplate('user/phone.sms.verification', ['code' => '123456']);

    expect($template->key)->toBe('user/phone.sms.verification')
        ->and($template->values)->toBe(['code' => '123456']);
});

test('a template renders its line in the current language with its values', function (): void {
    config(['app.name' => 'Kit']);
    $template = new SmsTemplate('user/phone.sms.verification', ['app' => 'Kit', 'code' => '123456', 'minutes' => 10]);

    expect($template->render())->toBe('Your Kit code is 123456. It expires in 10 minutes.');

    app()->setLocale('ms');

    expect($template->render())->toBe('Kod Kit anda ialah 123456. Kod ini luput dalam 10 minit.');
});

test('a template without a line is never sent as its key', function (): void {
    expect(fn (): string => new SmsTemplate('user/phone.sms.missing')->render())
        ->toThrow(LogicException::class, 'The SMS template user/phone.sms.missing has no line in the language en.');
});

test('a template whose key names a group of lines is refused when it renders', function (): void {
    trans()->addLines(['fixtures.sms.group.first' => 'First'], 'en');

    expect(fn (): string => new SmsTemplate('fixtures.sms.group')->render())
        ->toThrow(LogicException::class, 'The SMS template fixtures.sms.group has no line in the language en.');
});
