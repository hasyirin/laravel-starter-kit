<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Enums\MessageFailureReason;
use App\Domain\Shared\Message\Models\Message;
use App\Domain\Shared\Sms\Exceptions\CallingCodeNotAllowed;
use App\Domain\Shared\Sms\Exceptions\SmsContentProhibited;
use Tests\Fixtures\Exceptions\UnknownNumber;

test('a message names its channel with the label of the app, or with the name of the channel', function (string $channel, string $label): void {
    expect(Message::factory()->make(['channel' => $channel])->channel_label)->toBe($label);
})->with([
    'the email channel' => ['mail', 'Email'],
    'the sms channel' => ['sms', 'SMS'],
    'a channel with a short name' => ['pager', 'Pager'],
    'a channel class' => ['App\\Channels\\PagerChannel', 'Pager'],
    'a channel class with the word in the middle' => ['App\\Channels\\MultiChannelPush', 'Multi Channel Push'],
    'a class with the name Channel' => ['App\\Pager\\Channel', 'Channel'],
]);

test('the content of a message is the subject of an email and the text of each other channel', function (): void {
    expect(Message::factory()->make(['subject' => 'Letter issued', 'text_body' => 'The body.'])->content)->toBe('Letter issued')
        ->and(Message::factory()->make(['subject' => null, 'text_body' => 'The body.'])->content)->toBeNull()
        ->and(Message::factory()->sms()->make(['text_body' => 'Your letter is ready.'])->content)->toBe('Your letter is ready.');
});

test('a failed message stores the reason that its exception names, or else the class of the exception', function (Throwable $exception, string $type, MessageFailureReason $reason): void {
    $message = Message::factory()->sms()->create();

    $message->markAsFailed($exception);

    expect($message->error)->toBe(['type' => $type, 'code' => 0, 'message' => $exception->getMessage()])
        ->and($message->failure_reason)->toBe($reason);
})->with([
    'a gateway exception with a reason' => [fn (): Throwable => new UnknownNumber('The provider has no such number.'), 'invalid_recipient', MessageFailureReason::InvalidRecipient],
    'a calling code outside the list' => [fn (): Throwable => new CallingCodeNotAllowed, 'calling_code_not_allowed', MessageFailureReason::CallingCodeNotAllowed],
    'prohibited content' => [fn (): Throwable => new SmsContentProhibited('link'), 'prohibited_content', MessageFailureReason::ProhibitedContent],
    'an exception without a reason' => [fn (): Throwable => new RuntimeException('Something else went wrong.'), RuntimeException::class, MessageFailureReason::Unknown],
]);
