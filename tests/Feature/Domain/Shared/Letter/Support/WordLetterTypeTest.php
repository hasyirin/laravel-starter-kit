<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Actions\Letterhead\ResolveLetterhead;
use App\Domain\Shared\Letter\Actions\Rendering\BuildLetterView;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fixtures\Support\PermitWordLetter;

beforeEach(function (): void {
    config()->set('system.letters.types', ['permit-word' => PermitWordLetter::class]);
});

test('a Word letter type has no view', function (): void {
    new PermitWordLetter()->view();
})->throws(LogicException::class, 'no view');

test('a Word letter type has no kit letterhead and offers none', function (): void {
    $type = new PermitWordLetter;

    expect($type->letterhead())->toBeNull()
        ->and($type->offersLetterhead())->toBeFalse();
});

test('a Word letter type resolves no letterhead even when the letter asks for one', function (): void {
    $this->mock(ResolveLetterhead::class)->shouldNotReceive('execute');

    $view = BuildLetterView::make()->execute(
        type: new PermitWordLetter,
        referenceNumber: null,
        date: CarbonImmutable::parse('2026-03-01'),
        signerProfile: null,
        carbonCopies: [],
        withLetterhead: true,
        computerSigned: false,
        printer: User::factory()->create(),
    );

    expect($view->letterhead)->toBeNull();
});
