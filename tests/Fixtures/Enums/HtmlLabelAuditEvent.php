<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\Shared\Common\Contracts\Enums\IsAuditEvent;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Spatie\Activitylog\Models\Activity;

enum HtmlLabelAuditEvent: string implements IsAuditEvent
{
    use EnumExtension, InteractsWithLabel;

    case Flagged = 'flagged';

    public function label(): Htmlable
    {
        return new HtmlString('<i>Flagged &lt;script&gt;alert(1)&lt;/script&gt;</i>');
    }

    public function descriptionWithoutChanges(Activity $entry): ?string
    {
        return null;
    }
}
