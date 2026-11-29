<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Enums\MessageStatus;
use App\Domain\Shared\Message\Jobs\RecordDeliveryReport;
use App\Domain\Shared\Message\Models\Message;
use App\Domain\Shared\Message\Support\DeliveryReport;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

test('the job records the report on its message', function (): void {
    $message = Message::factory()->sms()->create(['provider_id' => 'msg-1001']);

    new RecordDeliveryReport(new DeliveryReport('sms', 'msg-1001', delivered: true))->handle();

    expect($message->refresh()->status)->toBe(MessageStatus::Delivered);
});

test('the job is the last try, so a report without a message goes to the log', function (): void {
    Queue::fake();
    Log::spy();

    new RecordDeliveryReport(new DeliveryReport('sms', 'msg-1001', delivered: true))->handle();

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once();
});

test('the job waits for the commit of an outer transaction', function (): void {
    config(['queue.default' => 'database']);

    DB::transaction(function (): void {
        dispatch(new RecordDeliveryReport(new DeliveryReport('sms', 'msg-1001', delivered: true)));

        expect(DB::table('jobs')->count())->toBe(0);
    });

    expect(new RecordDeliveryReport(new DeliveryReport('sms', 'msg-1001', delivered: true)))->toBeInstanceOf(ShouldQueueAfterCommit::class)
        ->and(DB::table('jobs')->count())->toBe(1);
});
