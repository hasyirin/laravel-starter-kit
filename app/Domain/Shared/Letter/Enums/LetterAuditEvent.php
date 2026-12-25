<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\Shared\Common\Contracts\Enums\IsAuditEvent;
use Spatie\Activitylog\Models\Activity;

enum LetterAuditEvent: string implements IsAuditEvent
{
    use EnumExtension, InteractsWithLabel;

    case PrintedManualLetter = 'printed-manual-letter';

    public function label(): string
    {
        return (string) __("common/audit.events.$this->value");
    }

    public function descriptionWithoutChanges(Activity $entry): ?string
    {
        return null;
    }
}
