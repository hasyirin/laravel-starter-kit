<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;

enum StringLabelPriority: string
{
    use EnumExtension;

    case High = 'high';

    public function label(): string
    {
        return 'High';
    }
}
