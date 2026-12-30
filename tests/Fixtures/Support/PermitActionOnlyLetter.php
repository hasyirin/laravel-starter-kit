<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

class PermitActionOnlyLetter extends PermitLetter
{
    public function creatableByHand(): bool
    {
        return false;
    }

    public function deletable(): bool
    {
        return false;
    }
}
