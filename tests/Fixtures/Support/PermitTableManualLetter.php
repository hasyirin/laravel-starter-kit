<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Support\Field;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Models\Permit;

class PermitTableManualLetter extends PermitManualLetter
{
    /**
     * @return list<Field>
     */
    public function fields(): array
    {
        return [...parent::fields(), $this->rows('rows')];
    }

    /**
     * @return list<Field>
     */
    public function extraFields(): array
    {
        return [...parent::extraFields(), $this->rows('lines')->optional()];
    }

    public function data(Model $source, CarbonImmutable $date): array
    {
        /** @var Permit $source */
        return [
            ...parent::data($source, $date),
            'rows' => [['item' => 'Pen', 'detail' => ['note' => $source->name]], ['item' => 'Ink', 'detail' => null]],
        ];
    }

    private function rows(string $name): Field
    {
        return Field::table($name, [Field::text('item'), Field::group('detail', 'Detail', [Field::text('note')])]);
    }
}
