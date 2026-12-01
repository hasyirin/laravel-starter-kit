<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Support;

use LogicException;

abstract class WordLetterType extends LetterType
{
    abstract public function template(): string;

    final public function view(): never
    {
        throw new LogicException('A Word letter type has no view. It renders from its Word template.');
    }

    final public function letterhead(): null
    {
        return null;
    }

    final public function offersLetterhead(): bool
    {
        return false;
    }
}
