<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Support\Field;

class PermitTemplatesLetter extends PermitWordLetter
{
    /**
     * @param  list<string>|null  $templatePaths
     * @param  list<Field>  $fields
     * @param  list<Field>  $extraFields
     */
    public function __construct(
        public ?array $templatePaths = null,
        public bool $everyFieldPlace = true,
        string $path = '',
        array $fields = [],
        array $extraFields = [],
        bool $carbonCopies = true,
    ) {
        parent::__construct(path: $path, fields: $fields, extraFields: $extraFields, carbonCopies: $carbonCopies);
    }

    /**
     * @return list<string>
     */
    public function templates(): array
    {
        if ($this->templatePaths === null) {
            return [$this->template()];
        }

        return $this->templatePaths;
    }

    public function requiresEveryFieldPlace(): bool
    {
        return $this->everyFieldPlace;
    }
}
