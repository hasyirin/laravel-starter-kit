<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\Shared\Common\Contracts\Enums\IsAuditEvent;
use Spatie\Activitylog\Models\Activity;

enum ExportAuditEvent: string implements IsAuditEvent
{
    use EnumExtension, InteractsWithLabel;

    case Exported = 'exported';

    public function label(): string
    {
        return 'Exported records';
    }

    public function descriptionWithoutChanges(Activity $entry): ?string
    {
        $count = $entry->getProperty('count');

        if (! is_int($count)) {
            return null;
        }

        return "Exported <b>{$count}</b> records.";
    }
}
