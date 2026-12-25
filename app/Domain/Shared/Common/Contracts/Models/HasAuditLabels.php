<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Contracts\Models;

use SensitiveParameter;

/**
 * The audit log calls these methods on a new instance of the model, so they cannot read the record.
 * A null result keeps the default label of the kit. auditValueLabel() never gets a null value.
 */
interface HasAuditLabels
{
    /**
     * @return array<string, string>
     */
    public function auditEvents(): array;

    public function auditFieldLabel(string $field): ?string;

    public function auditValueLabel(string $field, #[SensitiveParameter] mixed $value): ?string;
}
