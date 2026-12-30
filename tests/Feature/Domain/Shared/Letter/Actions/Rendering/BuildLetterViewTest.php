<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Actions\Rendering\BuildLetterView;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterView;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fixtures\Support\PermitManualLetter;
use Tests\Fixtures\Support\PermitNoCopiesLetter;

beforeEach(function (): void {
    config()->set('system.letters.types', ['manual' => PermitManualLetter::class, 'nocopies' => PermitNoCopiesLetter::class]);
});

function buildLetterViewWithCopies(LetterType $type): LetterView
{
    return BuildLetterView::make()->execute(
        type: $type,
        referenceNumber: null,
        date: CarbonImmutable::parse('2026-03-01'),
        signerProfile: null,
        carbonCopies: [new CarbonCopy('Head of Licensing')],
        withLetterhead: false,
        computerSigned: false,
        printer: User::factory()->make(),
    );
}

test('a type that offers carbon copies prints the stored carbon copies', function (): void {
    expect(buildLetterViewWithCopies(new PermitManualLetter)->carbonCopies)->toEqual([new CarbonCopy('Head of Licensing')]);
});

test('a type that offers no carbon copies prints none, even when the letter has stored carbon copies', function (): void {
    expect(buildLetterViewWithCopies(new PermitNoCopiesLetter)->carbonCopies)->toBeEmpty();
});
