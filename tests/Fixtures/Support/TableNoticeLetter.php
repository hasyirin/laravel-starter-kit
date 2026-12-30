<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Support\Field;

class TableNoticeLetter extends NoticeLetter
{
    /**
     * @return list<Field>
     */
    public function extraFields(): array
    {
        return [
            $this->notes('lines'),
            Field::group('box', 'Box', [$this->notes('rows')])->optional(),
        ];
    }

    private function notes(string $name): Field
    {
        return Field::table($name, [Field::group('detail', 'Detail', [Field::text('note')])])->optional();
    }
}
