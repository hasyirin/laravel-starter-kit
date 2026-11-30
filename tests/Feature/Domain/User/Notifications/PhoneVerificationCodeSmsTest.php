<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Models\Message;
use App\Domain\Shared\Sms\Contracts\SmsGateway;
use App\Domain\Shared\Sms\Support\SmsTemplate;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\PhoneVerificationCodeSms;
use Tests\Fixtures\Gateways\FakeGateway;

beforeEach(function (): void {
    config(['system.sms.calling_codes' => ['+60']]);
});

test('the sms names the app, the code, and when it expires', function (): void {
    config(['app.name' => 'Kit']);
    $user = User::factory()->make();
    $notification = new PhoneVerificationCodeSms('123456');

    $template = $notification->toSms($user);

    expect($notification->via($user))->toBe(['sms'])
        ->and($template)->toBeInstanceOf(SmsTemplate::class)
        ->and($template->key)->toBe('user/phone.sms.verification')
        ->and($template->values)->toBe(['app' => 'Kit', 'code' => '123456', 'minutes' => 10])
        ->and($template->render())->toBe('Your Kit code is 123456. It expires in 10 minutes.');
});

test('a user who reads malay gets the sms in malay, and the message log keeps that text', function (): void {
    config([
        'system.languages' => ['en' => 'English', 'ms' => 'Bahasa Melayu'],
        'app.name' => 'Kit',
    ]);
    app()->instance(SmsGateway::class, $gateway = new FakeGateway);
    $user = User::factory()->unverifiedPhone()->create(['language' => 'ms']);

    $user->notify(new PhoneVerificationCodeSms('123456'));

    expect($gateway->sent[0]['message'])->toBe('Kod Kit anda ialah 123456. Kod ini luput dalam 10 minit.')
        ->and(Message::query()->sole()->text_body)->toBe('Kod Kit anda ialah [hidden]. Kod ini luput dalam 10 minit.')
        ->and(app()->getLocale())->toBe('en');
});

test('the message log keeps the text of a phone verification sms and hides its code', function (): void {
    config(['app.name' => 'Kit']);
    app()->instance(SmsGateway::class, $gateway = new FakeGateway);
    $user = User::factory()->unverifiedPhone()->create();

    $user->notify(new PhoneVerificationCodeSms('123456'));

    $message = Message::query()->sole();
    expect($message->text_body)->toBe('Your Kit code is [hidden]. It expires in 10 minutes.')
        ->and($message->payload)->toBeNull()
        ->and($gateway->sent[0]['message'])->toBe('Your Kit code is 123456. It expires in 10 minutes.');
});
