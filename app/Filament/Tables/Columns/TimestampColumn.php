<?php

declare(strict_types=1);

namespace App\Filament\Tables\Columns;

use App\Domain\User\Support\Preferences;
use DateTimeInterface;
use Filament\Tables\Columns\TextColumn;
use Override;

class TimestampColumn extends TextColumn
{
    private const array MODEL_TIMESTAMPS = ['created_at', 'updated_at', 'deleted_at'];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->formatStateUsing(fn (?DateTimeInterface $state): ?string => Preferences::current()->datetime($state))
            ->alignEnd();

        $this->labelModelTimestamp();
    }

    private function labelModelTimestamp(): void
    {
        $name = $this->getName();

        if ($this->label !== null || ! in_array($name, self::MODEL_TIMESTAMPS, true)) {
            return;
        }

        $this->label(fn (): string => (string) __("common/timestamps.{$name}"));
    }
}
