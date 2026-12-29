<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Support;

class AttributeName
{
    public static function fromLabel(string $label): string
    {
        $restOfFirstWord = str($label)->before(' ')->substr(1);

        if ($restOfFirstWord->isMatch('/\p{Lu}/u')) {
            return $label;
        }

        return str($label)->lcfirst()->value();
    }
}
