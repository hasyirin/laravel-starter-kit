<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

class ActionOnlyNoticeLetter extends NoticeLetter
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
