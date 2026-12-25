<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Contracts\Enums;

use BackedEnum;
use Spatie\Activitylog\Models\Activity;

/**
 * The audit log calls descriptionWithoutChanges() for an entry with no changed fields.
 * A null result keeps the text of the kit. The text is plain, so the page escapes it.
 */
interface IsAuditEvent extends BackedEnum, HasLabel
{
    public function descriptionWithoutChanges(Activity $entry): ?string;
}
