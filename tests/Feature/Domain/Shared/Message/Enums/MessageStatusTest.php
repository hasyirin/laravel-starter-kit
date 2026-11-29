<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Enums\MessageStatus;
use Filament\Support\Icons\Heroicon;

test('each status has its label, color, and icon', function (MessageStatus $status, string $label, string $color, Heroicon $icon): void {
    expect($status->label())->toBe($label)
        ->and($status->color())->toBe($color)
        ->and($status->icon())->toBe($icon);
})->with([
    'sending' => [MessageStatus::Sending, 'Sending', 'amber', Heroicon::OutlinedClock],
    'sent' => [MessageStatus::Sent, 'Sent', 'green', Heroicon::OutlinedCheckCircle],
    'delivered' => [MessageStatus::Delivered, 'Delivered', 'green', Heroicon::OutlinedCheckBadge],
    'undelivered' => [MessageStatus::Undelivered, 'Undelivered', 'red', Heroicon::OutlinedExclamationCircle],
    'failed' => [MessageStatus::Failed, 'Failed', 'red', Heroicon::OutlinedXCircle],
]);
