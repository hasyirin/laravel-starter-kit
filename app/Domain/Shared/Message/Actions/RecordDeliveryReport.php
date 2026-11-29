<?php

declare(strict_types=1);

namespace App\Domain\Shared\Message\Actions;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Message\Enums\MessageFailureReason;
use App\Domain\Shared\Message\Enums\MessageStatus;
use App\Domain\Shared\Message\Jobs\RecordDeliveryReport as RecordDeliveryReportJob;
use App\Domain\Shared\Message\Models\Message;
use App\Domain\Shared\Message\Support\DeliveryReport;

class RecordDeliveryReport
{
    use Actionable;

    public function execute(DeliveryReport $report, bool $lastTry = false): void
    {
        $messages = Message::query()
            ->where('channel', $report->channel)
            ->where('provider_id', $report->providerId)
            ->whereIn('status', [MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Undelivered])
            ->limit(2)
            ->get();

        if ($messages->count() > 1) {
            logger()->warning('A delivery report matches more than one message in the message log, so the app ignored it.', $this->context($report));

            return;
        }

        $message = $messages->first();

        if ($message === null) {
            $this->retry($report, $lastTry);

            return;
        }

        if ($message->status === MessageStatus::Delivered) {
            return;
        }

        $message->fill([
            'status' => $report->delivered ? MessageStatus::Delivered : MessageStatus::Undelivered,
            'error' => $this->error($report),
            'delivery_description' => $report->description,
            'delivery_carrier' => $report->carrier,
        ]);

        if ($message->isClean()) {
            return;
        }

        $message->update(['delivery_reported_at' => $report->reportedAt ?? now()]);
    }

    private function retry(DeliveryReport $report, bool $lastTry): void
    {
        if ($lastTry) {
            logger()->warning('A delivery report found no message in the message log.', $this->context($report));

            return;
        }

        dispatch(new RecordDeliveryReportJob($report))->delay(now()->addSeconds(30));
    }

    /**
     * @return array{type: string, code: int, message: string}|null
     */
    private function error(DeliveryReport $report): ?array
    {
        if ($report->delivered || ! $report->reason instanceof MessageFailureReason) {
            return null;
        }

        return ['type' => $report->reason->value, 'code' => 0, 'message' => ''];
    }

    /**
     * @return array{channel: string, provider_id: string}
     */
    private function context(DeliveryReport $report): array
    {
        return ['channel' => $report->channel, 'provider_id' => $report->providerId];
    }
}
