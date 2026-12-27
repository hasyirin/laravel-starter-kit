<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Enums;

enum StepAccessKind: string
{
    case Permission = 'permission';
    case Holder = 'holder';
    case Owner = 'owner';
    case System = 'system';
}
