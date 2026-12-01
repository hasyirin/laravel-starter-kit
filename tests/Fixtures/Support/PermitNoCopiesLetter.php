<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

class PermitNoCopiesLetter extends PermitManualLetter
{
    public function offersCarbonCopies(): bool
    {
        return false;
    }
}
