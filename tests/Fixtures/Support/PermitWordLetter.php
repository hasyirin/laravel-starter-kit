<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\WordLetterType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Models\Permit;

class PermitWordLetter extends WordLetterType
{
    /**
     * @param  list<Field>  $fields
     * @param  list<Field>  $extraFields
     */
    public function __construct(
        public string $path = '',
        public array $fields = [],
        public array $extraFields = [],
        public SignerRequirement $signer = SignerRequirement::Optional,
        public bool $carbonCopies = true,
        public bool $computerSigned = false,
        public string $locale = 'en',
    ) {}

    public function template(): string
    {
        return $this->path;
    }

    public function fields(): array
    {
        return $this->fields;
    }

    public function extraFields(): array
    {
        return $this->extraFields;
    }

    public function source(): string
    {
        return Permit::class;
    }

    public function data(Model $source, CarbonImmutable $date): array
    {
        return [];
    }

    public function signer(): SignerRequirement
    {
        return $this->signer;
    }

    public function offersCarbonCopies(): bool
    {
        return $this->carbonCopies;
    }

    public function offersComputerSigned(): bool
    {
        return $this->computerSigned;
    }

    public function locale(): string
    {
        return $this->locale;
    }
}
