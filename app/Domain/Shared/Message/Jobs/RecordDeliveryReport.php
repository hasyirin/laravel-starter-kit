<?php

declare(strict_types=1);

namespace App\Domain\Shared\Message\Jobs;

use App\Domain\Shared\Message\Actions\RecordDeliveryReport as RecordDeliveryReportAction;
use App\Domain\Shared\Message\Support\DeliveryReport;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

class RecordDeliveryReport implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public DeliveryReport $report) {}

    public function handle(): void
    {
        RecordDeliveryReportAction::make()->execute($this->report, lastTry: true);
    }
}
