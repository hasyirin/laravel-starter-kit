<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Actions\Rendering;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Letter\Actions\Letterhead\ResolveLetterhead;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterView;
use App\Domain\Shared\Letter\Support\WordLetterType;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Placement;
use Carbon\CarbonImmutable;

class BuildLetterView
{
    use Actionable;

    /**
     * @param  list<CarbonCopy>  $carbonCopies
     */
    public function execute(
        LetterType $type,
        ?string $referenceNumber,
        CarbonImmutable $date,
        ?Profile $signerProfile,
        array $carbonCopies,
        bool $withLetterhead,
        bool $computerSigned,
        User $printer,
    ): LetterView {
        $letterhead = $withLetterhead && ! $type instanceof WordLetterType
            ? ResolveLetterhead::make()->execute(
                $type,
                $signerProfile instanceof Profile ? Placement::of($signerProfile) : null,
                Placement::of($printer->profile),
            )
            : null;

        return new LetterView(
            referenceNumber: $referenceNumber,
            date: $date,
            formattedDate: $type->letterDate($date),
            signerName: $signerProfile?->name,
            signerPosition: $signerProfile?->position?->name,
            carbonCopies: $type->offersCarbonCopies() ? $carbonCopies : [],
            letterhead: $letterhead,
            computerSigned: $computerSigned,
        );
    }
}
