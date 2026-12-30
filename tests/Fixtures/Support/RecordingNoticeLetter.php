<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\User\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;

class RecordingNoticeLetter extends NumberedNoticeLetter
{
    /**
     * @var list<array{letter: Letter, reference: ?string, stored: ?string, source: Model, printer: User}>
     */
    public array $calls = [];

    /**
     * @param  (Closure(Letter, Model, User): void)|null  $reaction
     */
    public function __construct(public NumberingMode $mode = NumberingMode::Automatic, public ?Closure $reaction = null)
    {
        parent::__construct();
    }

    /**
     * @param  (Closure(Letter, Model, User): void)|null  $reaction
     */
    public static function bind(NumberingMode $mode = NumberingMode::Automatic, ?Closure $reaction = null): self
    {
        $type = new self($mode, $reaction);
        app()->instance(self::class, $type);

        return $type;
    }

    public function numbering(): NumberingMode
    {
        return $this->mode;
    }

    public function numbered(Letter $letter, Model $source, User $printer): void
    {
        $this->calls[] = [
            'letter' => $letter,
            'reference' => $letter->reference_number,
            'stored' => $letter->fresh()?->reference_number,
            'source' => $source,
            'printer' => $printer,
        ];

        if ($this->reaction instanceof Closure) {
            ($this->reaction)($letter, $source, $printer);
        }
    }
}
