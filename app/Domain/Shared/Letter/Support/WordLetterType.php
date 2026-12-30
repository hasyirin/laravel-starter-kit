<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Support;

use Illuminate\Database\Eloquent\Model;
use LogicException;

abstract class WordLetterType extends LetterType
{
    abstract public function template(): string;

    /**
     * @return string
     */
    public function templateFor(?Model $source)
    {
        return $this->template();
    }

    /**
     * @return list<string>
     */
    public function templates()
    {
        return [$this->template()];
    }

    /**
     * @return bool
     */
    public function requiresEveryFieldPlace()
    {
        return true;
    }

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
