<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Actions\RecordDeliveryReport;
use App\Domain\Shared\Message\Enums\MessageFailureReason;
use App\Domain\Shared\Message\Enums\MessageStatus;
use App\Domain\Shared\Message\Jobs\RecordDeliveryReport as RecordDeliveryReportJob;
use App\Domain\Shared\Message\Models\Message;
use App\Domain\Shared\Message\Support\DeliveryReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

function deliveryReport(bool $delivered, ?MessageFailureReason $reason = null, string $channel = 'sms', string $providerId = 'msg-1001', ?string $description = null): DeliveryReport
{
    return new DeliveryReport(
        channel: $channel,
        providerId: $providerId,
        delivered: $delivered,
        reportedAt: CarbonImmutable::parse('2026-11-29 10:15:00'),
        description: $description ?? ($delivered ? 'DELIVRD' : 'EXPIRED'),
        carrier: 'Maxis',
        reason: $reason,
    );
}

test('a delivered report makes a sent message delivered and records the report', function (): void {
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Delivered)
        ->and($message->delivery_reported_at?->toDateTimeString())->toBe('2026-11-29 10:15:00')
        ->and($message->delivery_description)->toBe('DELIVRD')
        ->and($message->delivery_carrier)->toBe('Maxis')
        ->and($message->error)->toBeNull();
});

test('an undelivered report makes a sent message undelivered and records the report and its reason', function (): void {
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: false, reason: MessageFailureReason::Expired));

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Undelivered)
        ->and($message->delivery_reported_at?->toDateTimeString())->toBe('2026-11-29 10:15:00')
        ->and($message->delivery_description)->toBe('EXPIRED')
        ->and($message->delivery_carrier)->toBe('Maxis')
        ->and($message->error)->toBe(['type' => 'expired', 'code' => 0, 'message' => ''])
        ->and($message->failure_reason)->toBe(MessageFailureReason::Expired)
        ->and($message->failed_at)->toBeNull();
});

test('an undelivered report without a reason leaves the error empty', function (): void {
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: false));

    expect($message->refresh()->status)->toBe(MessageStatus::Undelivered)
        ->and($message->error)->toBeNull();
});

test('a report without a time records the time it arrives', function (): void {
    $this->freezeSecond();
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(new DeliveryReport('sms', 'msg-1001', delivered: true));

    expect($message->refresh()->delivery_reported_at?->eq(now()))->toBeTrue();
});

test('a delivered report changes nothing on a delivered message', function (): void {
    $message = Message::factory()->delivered()->create(['provider_id' => 'msg-1001']);
    $before = $message->refresh()->getAttributes();

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    expect($message->refresh()->getAttributes())->toBe($before);
});

test('an undelivered report changes nothing on a delivered message, because delivered is final', function (): void {
    $message = Message::factory()->delivered()->create(['provider_id' => 'msg-1001']);
    $before = $message->refresh()->getAttributes();

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: false, reason: MessageFailureReason::Expired));

    expect($message->refresh()->getAttributes())->toBe($before);
});

test('a delivered report makes an undelivered message delivered, records the new report, and clears the error', function (): void {
    $message = Message::factory()->undelivered()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Delivered)
        ->and($message->delivery_reported_at?->toDateTimeString())->toBe('2026-11-29 10:15:00')
        ->and($message->delivery_description)->toBe('DELIVRD')
        ->and($message->delivery_carrier)->toBe('Maxis')
        ->and($message->error)->toBeNull()
        ->and($message->failed_at)->toBeNull();
});

test('an undelivered report on an undelivered message records the new report and its error', function (): void {
    $message = Message::factory()->undelivered()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: false, reason: MessageFailureReason::Rejected, description: 'REJECTD'));

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Undelivered)
        ->and($message->delivery_reported_at?->toDateTimeString())->toBe('2026-11-29 10:15:00')
        ->and($message->delivery_description)->toBe('REJECTD')
        ->and($message->delivery_carrier)->toBe('Maxis')
        ->and($message->error)->toBe(['type' => 'rejected', 'code' => 0, 'message' => '']);
});

test('the same report twice leaves the message as one report does', function (bool $delivered): void {
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);
    $report = deliveryReport(delivered: $delivered, reason: MessageFailureReason::Expired);

    RecordDeliveryReport::make()->execute($report);
    $once = $message->refresh()->getAttributes();

    RecordDeliveryReport::make()->execute($report);

    expect($message->refresh()->getAttributes())->toBe($once);
})->with(['delivered' => [true], 'undelivered' => [false]]);

test('a report finds its message on any channel', function (): void {
    $message = Message::factory()->create(['provider_id' => '<abc@mail.example.com>']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true, channel: 'mail', providerId: '<abc@mail.example.com>'));

    expect($message->refresh()->status)->toBe(MessageStatus::Delivered);
});

test('a report on a failed or sending message counts as a report without a message', function (string $state): void {
    Queue::fake();
    $message = Message::factory()->sms()->{$state}()->create(['provider_id' => 'msg-1001']);
    $before = $message->refresh()->getAttributes();

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    expect($message->refresh()->getAttributes())->toBe($before);
    Queue::assertPushed(RecordDeliveryReportJob::class, 1);
})->with(['failed' => ['failed'], 'sending' => ['sending']]);

test('a report changes only the message with its channel and provider id', function (): void {
    $other = Message::factory()->sms()->create(['provider_id' => 'msg-2002']);
    $mail = Message::factory()->create(['provider_id' => 'msg-1001']);
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    expect($message->refresh()->status)->toBe(MessageStatus::Delivered)
        ->and($other->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($mail->refresh()->status)->toBe(MessageStatus::Sent);
});

test('a report that matches two messages changes neither, warns with the channel and provider id only, and does not try again', function (): void {
    Queue::fake();
    Log::spy();
    $first = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);
    $second = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    expect($first->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($second->refresh()->status)->toBe(MessageStatus::Sent);
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $text, array $context): bool => $context === ['channel' => 'sms', 'provider_id' => 'msg-1001']);
});

test('a report without a message tries again in 30 seconds on its first try, and changes nothing else', function (): void {
    $this->freezeSecond();
    Queue::fake();
    Log::spy();
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-2002']);
    $before = $message->refresh()->getAttributes();
    $report = deliveryReport(delivered: true);

    RecordDeliveryReport::make()->execute($report);

    Queue::assertPushed(RecordDeliveryReportJob::class, 1);
    Queue::assertPushed(RecordDeliveryReportJob::class, fn (RecordDeliveryReportJob $job): bool => $job->report === $report && $job->delay instanceof DateTimeInterface && now()->addSeconds(30)->eq($job->delay));
    expect($message->refresh()->getAttributes())->toBe($before);
    Log::shouldNotHaveReceived('warning');
});

test('a report without a message on its last try warns with the channel and provider id only, and does not try again', function (): void {
    Queue::fake();
    Log::spy();

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true), lastTry: true);

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $text, array $context): bool => $context === ['channel' => 'sms', 'provider_id' => 'msg-1001']);
});

test('the same report without a time twice keeps the time of the first report', function (): void {
    $this->freezeSecond();
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);
    $report = new DeliveryReport('sms', 'msg-1001', delivered: false, description: 'EXPIRED', carrier: 'Maxis', reason: MessageFailureReason::Expired);

    RecordDeliveryReport::make()->execute($report);
    $once = $message->refresh()->getAttributes();

    $this->travel(5)->minutes();
    RecordDeliveryReport::make()->execute($report);

    expect($message->refresh()->getAttributes())->toBe($once);
});

test('an undelivered report without a reason clears the error of an undelivered message', function (): void {
    $message = Message::factory()->undelivered()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: false));

    expect($message->refresh()->status)->toBe(MessageStatus::Undelivered)
        ->and($message->error)->toBeNull();
});

test('a report on a deleted message counts as a report without a message', function (): void {
    Queue::fake();
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);
    $message->delete();

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true));

    expect(Message::withTrashed()->findOrFail($message->id)->status)->toBe(MessageStatus::Sent);
    Queue::assertPushed(RecordDeliveryReportJob::class, 1);
});

test('a delivered report with a reason stores no error', function (): void {
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    RecordDeliveryReport::make()->execute(deliveryReport(delivered: true, reason: MessageFailureReason::Expired));

    expect($message->refresh()->status)->toBe(MessageStatus::Delivered)
        ->and($message->error)->toBeNull();
});
