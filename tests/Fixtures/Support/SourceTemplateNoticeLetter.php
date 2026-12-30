<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Organization\Models\Organization;
use Illuminate\Database\Eloquent\Model;

class SourceTemplateNoticeLetter extends WordNoticeLetter
{
    /**
     * @param  array<string, string>  $templatesByName
     */
    public function __construct(public array $templatesByName = [], public string $blankTemplate = '') {}

    public function templateFor(?Model $source): string
    {
        if (! $source instanceof Organization) {
            return $this->blankTemplate;
        }

        return $this->templatesByName[$source->name] ?? $this->template();
    }

    /**
     * @return list<string>
     */
    public function templates(): array
    {
        return [$this->template(), ...array_values($this->templatesByName), $this->blankTemplate];
    }

    public function requiresEveryFieldPlace(): bool
    {
        return false;
    }
}
