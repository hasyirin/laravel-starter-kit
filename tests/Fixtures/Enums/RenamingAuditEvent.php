<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\Shared\Common\Contracts\Enums\IsAuditEvent;
use Spatie\Activitylog\Models\Activity;

enum RenamingAuditEvent: string implements IsAuditEvent
{
    use EnumExtension, InteractsWithLabel;

    case Created = 'created';

    public function label(): string
    {
        return 'Added';
    }

    public function descriptionWithoutChanges(Activity $entry): ?string
    {
        return null;
    }
}
