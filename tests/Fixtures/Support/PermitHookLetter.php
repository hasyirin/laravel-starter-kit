<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\User\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;

class PermitHookLetter extends PermitLetter
{
    /**
     * @param  (Closure(): void)|null  $reaction
     */
    public function __construct(public NumberingMode $mode = NumberingMode::Manual, public ?Closure $reaction = null) {}

    /**
     * @param  Closure(): void  $reaction
     */
    public static function bind(NumberingMode $mode, Closure $reaction): void
    {
        app()->instance(self::class, new self($mode, $reaction));
    }

    public function numbering(): NumberingMode
    {
        return $this->mode;
    }

    /**
     * @return list<Field>
     */
    public function extraFields(): array
    {
        return [
            Field::text('remark')->optional(),
            Field::table('lines', [Field::text('item')])->optional(),
        ];
    }

    public function numbered(Letter $letter, Model $source, User $printer): void
    {
        if ($this->reaction instanceof Closure) {
            ($this->reaction)();
        }
    }
}
