<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\WordLetterType;
use App\Domain\Shared\Organization\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class WordNoticeLetter extends WordLetterType
{
    public function template(): string
    {
        return base_path('tests/Fixtures/Word/letters/notice.docx');
    }

    /**
     * @return Field[]
     */
    public function fields(): array
    {
        return [
            Field::text('organizationName'),
            Field::lines('address'),
            Field::date('issuedOn'),
            Field::number('fee'),
            Field::yesNo('urgent'),
            Field::choice('status', ['approved' => 'Approved', 'rejected' => 'Rejected']),
            Field::list('conditions'),
            Field::table('items', [Field::text('name'), Field::number('amount')]),
            Field::image('crest')->optional(),
            Field::group('works', 'Works', [Field::text('contractor')->optional()]),
        ];
    }

    /**
     * @return Field[]
     */
    public function extraFields(): array
    {
        return [Field::text('remark'), Field::image('stamp')->optional()];
    }

    public function source(): string
    {
        return Organization::class;
    }

    public function data(Model $source, CarbonImmutable $date): array
    {
        /** @var Organization $source */
        return [
            'organizationName' => $source->name,
            'address' => "1 Example Road\n50000 Kuala Lumpur",
            'issuedOn' => $date->toDateString(),
            'fee' => 50,
            'urgent' => false,
            'status' => 'approved',
            'conditions' => ['Keep this notice on site.', 'Show this notice on request.'],
            'items' => [['name' => 'Notice fee', 'amount' => 50]],
            'crest' => null,
            'works' => ['contractor' => 'Example Works'],
        ];
    }

    public function keepsPrints(): bool
    {
        return true;
    }

    public function offersComputerSigned(): bool
    {
        return true;
    }

    public function numbering(): NumberingMode
    {
        return NumberingMode::Automatic;
    }

    public function reference(int $number, Letter $letter): string
    {
        return "W/{$number}";
    }
}
