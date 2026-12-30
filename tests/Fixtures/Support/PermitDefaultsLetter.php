<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Support\Field;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Models\Permit;

class PermitDefaultsLetter extends PermitLetter
{
    public int $calls = 0;

    /**
     * @param  list<string>  $locked
     * @param  class-string<Model>  $sourceClass
     */
    public function __construct(
        public bool $withRemark = true,
        public array $locked = ['remark'],
        public string $sourceClass = Permit::class,
        public bool $allowed = true,
        public bool $byHand = true,
    ) {}

    /**
     * @param  list<string>  $locked
     * @param  class-string<Model>  $sourceClass
     */
    public static function bind(
        bool $withRemark = true,
        array $locked = ['remark'],
        string $sourceClass = Permit::class,
        bool $allowed = true,
        bool $byHand = true,
    ): self {
        $type = new self($withRemark, $locked, $sourceClass, $allowed, $byHand);

        app()->instance(self::class, $type);

        return $type;
    }

    public function source(): string
    {
        return $this->sourceClass;
    }

    public function allowedFor(User $printer): bool
    {
        return $this->allowed;
    }

    public function creatableByHand(): bool
    {
        return $this->byHand;
    }

    /**
     * @return list<string>
     */
    public function lockedFields(): array
    {
        return $this->locked;
    }

    /**
     * @return list<Field>
     */
    public function extraFields(): array
    {
        return [
            Field::text('remark'),
            Field::text('note')->optional(),
            Field::date('due'),
            Field::list('items'),
            Field::group('guarantor', 'Guarantor', [Field::text('name'), Field::image('photo')->optional()]),
            Field::image('stamp')->optional(),
            Field::table('lines', [Field::text('item'), Field::group('detail', 'Detail', [Field::text('note')])])->optional(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function extraDefaults(Model $source, User $user): array
    {
        $this->calls++;

        $name = $source instanceof Permit ? $source->name : '';

        return [
            'remark' => $this->withRemark ? "Permit {$name}" : '',
            'note' => "Prepared by {$user->name}",
            'due' => CarbonImmutable::parse('2026-05-06'),
            'items' => ['First', 'Second'],
            'guarantor' => ['name' => 'Ali', 'photo' => 'not-an-image'],
            'stamp' => 'not-an-image',
            'lines' => [['item' => 'Pen', 'detail' => ['note' => 'Blue']], ['item' => 'Ink', 'detail' => null]],
            'unknown' => 'Ignored',
        ];
    }
}
