<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithColor;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\User\Contracts\Enums\IsSignInResult;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

enum HtmlLabelSignInResult: string implements IsSignInResult
{
    use EnumExtension, InteractsWithColor, InteractsWithLabel;

    case Refused = 'refused';

    public function label(): Htmlable
    {
        return new HtmlString('<b>Refused &amp; logged</b>');
    }

    public function color(): string
    {
        return match ($this) {
            self::Refused => 'red',
        };
    }
}
