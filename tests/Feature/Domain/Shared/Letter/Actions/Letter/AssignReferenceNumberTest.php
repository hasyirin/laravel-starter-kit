<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Letter\Actions\Letter\AssignReferenceNumber;
use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use Hasyirin\RunningNumber\Models\RunningNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Support\NoticeLetter;
use Tests\Fixtures\Support\NumberedNoticeLetter;
use Tests\Fixtures\Support\RecordingNoticeLetter;
use Tests\Fixtures\Support\YearlyNoticeLetter;

beforeEach(function (): void {
    config(['system.letters.types' => [
        'numbered' => NumberedNoticeLetter::class,
        'notice' => NoticeLetter::class,
        'yearly' => YearlyNoticeLetter::class,
        'recording' => RecordingNoticeLetter::class,
    ]]);
    $this->organization = Organization::factory()->create();
    $this->printer = User::factory()->create();
    Profile::factory()->for($this->organization)->for($this->printer)->create();
});

function userIn(Organization $organization): User
{
    $user = User::factory()->create();
    Profile::factory()->for($organization)->for($user)->create();

    return $user;
}

function assignNumber(Letter $letter, ?User $printer = null): Letter
{
    return AssignReferenceNumber::make()->execute($letter, $printer ?? test()->printer);
}

test('assigning twice gives one number', function (): void {
    $letter = Letter::factory()->ofType('numbered')->create();

    assignNumber($letter);
    assignNumber($letter);

    expect($letter->fresh()?->reference_number)->toBe('N/1')
        ->and(assignNumber(Letter::factory()->ofType('numbered')->create())->reference_number)->toBe('N/2');
});

test('two letters of one sequence get 1 and 2', function (): void {
    $first = assignNumber(Letter::factory()->ofType('numbered')->create());
    $second = assignNumber(Letter::factory()->ofType('numbered')->create());

    expect([$first->sequence_number, $second->sequence_number])->toBe([1, 2])
        ->and([$first->reference_number, $second->reference_number])->toBe(['N/1', 'N/2'])
        ->and($first->sequence_key)->toBe("numbered:{$this->organization->id}")
        ->and($first->sequence_cycle)->toBe(1);
});

test('two organizations get separate sequences', function (): void {
    $other = userIn(Organization::factory()->create());

    $first = assignNumber(Letter::factory()->ofType('numbered')->create());
    $second = assignNumber(Letter::factory()->ofType('numbered')->create(), $other);

    expect([$first->reference_number, $second->reference_number])->toBe(['N/1', 'N/1'])
        ->and($first->sequence_key)->not->toBe($second->sequence_key);
});

test('the key uses the signature profile, not the newest profile', function (): void {
    $signingOrganization = Organization::factory()->create();
    $signer = userIn($signingOrganization);
    $letter = Letter::factory()->ofType('numbered')->create();
    $letter->act(Act::Sign, $signer);
    Profile::factory()->for(Organization::factory())->for($signer)->create();

    expect(assignNumber($letter)->sequence_key)->toBe("numbered:{$signingOrganization->id}");
});

test('without a signer the key uses the printer organization', function (): void {
    expect(assignNumber(Letter::factory()->ofType('numbered')->create())->sequence_key)->toBe("numbered:{$this->organization->id}");
});

test('a printer without an organization and no signer is refused', function (): void {
    $printer = User::factory()->create();

    expect(fn (): Letter => assignNumber(Letter::factory()->ofType('numbered')->create(), $printer))
        ->toThrow(ValidationException::class, __('letters/letters.organization_required'));
});

test('the key does not change when the signer changes after the number', function (): void {
    $letter = Letter::factory()->ofType('numbered')->create();
    assignNumber($letter);
    $key = $letter->fresh()?->sequence_key;

    $letter->act(Act::Sign, userIn(Organization::factory()->create()));
    assignNumber($letter);

    expect($letter->fresh()?->sequence_key)->toBe($key);
});

test('an empty date becomes today', function (): void {
    $this->travelTo('2026-05-06 10:00:00');

    expect(assignNumber(Letter::factory()->ofType('numbered')->create())->date?->toDateString())->toBe('2026-05-06');
});

test('a kept date stays', function (): void {
    $letter = Letter::factory()->ofType('numbered')->create(['date' => '2026-01-02']);

    expect(assignNumber($letter)->date?->toDateString())->toBe('2026-01-02');
});

test('manual numbering without a reference number is refused', function (): void {
    expect(fn (): Letter => assignNumber(Letter::factory()->ofType('notice')->create()))->toThrow(ValidationException::class);
});

test('manual numbering keeps a typed reference number', function (): void {
    $letter = Letter::factory()->ofType('notice')->create(['reference_number' => 'REF/9']);

    expect(assignNumber($letter)->reference_number)->toBe('REF/9');
});

test('a yearly sequence starts again at 1 in the next year', function (): void {
    $this->travelTo('2026-12-31 10:00:00');
    $last = assignNumber(Letter::factory()->ofType('yearly')->create());

    $this->travelTo('2027-01-02 10:00:00');
    $next = assignNumber(Letter::factory()->ofType('yearly')->create());

    expect($last->reference_number)->toBe('N/1/2026')
        ->and($next->reference_number)->toBe('N/1/2027')
        ->and($next->sequence_cycle)->toBe(2);
});

test('a stale second instance gets the first instance number', function (): void {
    $letter = Letter::factory()->ofType('numbered')->create();
    $stale = Letter::query()->findOrFail($letter->id);

    assignNumber($letter);
    $second = assignNumber($stale);

    expect($second->reference_number)->toBe('N/1')
        ->and($stale->reference_number)->toBe('N/1')
        ->and(assignNumber(Letter::factory()->ofType('numbered')->create())->reference_number)->toBe('N/2');
});

test('a backdated letter takes the year of the day its number is given', function (): void {
    $this->travelTo('2026-12-30 10:00:00');
    assignNumber(Letter::factory()->ofType('yearly')->create());

    $this->travelTo('2027-01-05 10:00:00');
    $letter = assignNumber(Letter::factory()->ofType('yearly')->create(['date' => '2026-12-20']));

    expect($letter->reference_number)->toBe('N/1/2027')
        ->and($letter->date?->toDateString())->toBe('2026-12-20');
});

test('a number that repeats the reference of a deleted letter is refused and not used', function (): void {
    $key = "numbered:{$this->organization->id}";
    assignNumber(Letter::factory()->ofType('numbered')->create());
    Letter::factory()->ofType('numbered')->create(['sequence_key' => $key, 'reference_number' => 'N/2'])->delete();
    $letter = Letter::factory()->ofType('numbered')->create();

    expect(fn (): Letter => assignNumber($letter))->toThrow(LogicException::class, 'numbered');
    expect(RunningNumber::query()->type("letter:{$key}")->value('number'))->toBe(1)
        ->and($letter->fresh()?->reference_number)->toBeNull();
});

test('the key uses the organization of a deleted signature profile', function (): void {
    $signingOrganization = Organization::factory()->create();
    $signer = userIn($signingOrganization);
    $letter = Letter::factory()->ofType('numbered')->create();
    $letter->act(Act::Sign, $signer);
    Profile::query()->where('user_id', $signer->id)->delete();

    expect(assignNumber($letter)->sequence_key)->toBe("numbered:{$signingOrganization->id}");
});

test('a letter that already has a reference number but no date gets today', function (): void {
    $this->travelTo('2026-05-06 10:00:00');
    $letter = Letter::factory()->ofType('notice')->create(['reference_number' => 'REF/9']);

    assignNumber($letter);

    expect($letter->fresh()?->date?->toDateString())->toBe('2026-05-06');
});

test('the first number calls the numbered hook once with the stored number, the source and the printer', function (): void {
    $type = RecordingNoticeLetter::bind();
    $letter = Letter::factory()->ofType('recording')->create();
    $source = $letter->source;

    assignNumber($letter);

    expect($type->calls)->toHaveCount(1)
        ->and($type->calls[0]['reference'])->toBe('N/1')
        ->and($type->calls[0]['stored'])->toBe('N/1')
        ->and($type->calls[0]['source'])->toBe($source)
        ->and($type->calls[0]['printer'])->toBe($this->printer);
});

test('without a loaded source the numbered hook gets the source of the letter', function (): void {
    $type = RecordingNoticeLetter::bind();
    $letter = Letter::factory()->ofType('recording')->create();

    assignNumber($letter);

    expect($type->calls[0]['source']->is($letter->source))->toBeTrue();
});

test('a reprint does not call the numbered hook', function (): void {
    $type = RecordingNoticeLetter::bind();
    $letter = Letter::factory()->ofType('recording')->create();

    assignNumber($letter);
    assignNumber($letter);
    assignNumber(Letter::query()->findOrFail($letter->id));

    expect($type->calls)->toHaveCount(1);
});

test('a typed reference number at the print does not call the numbered hook', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::Manual);

    assignNumber(Letter::factory()->ofType('recording')->create(['reference_number' => 'REF/9']));

    expect($type->calls)->toBeEmpty();
});

test('a throw in the numbered hook at the print leaves no number and does not move the sequence', function (): void {
    $type = RecordingNoticeLetter::bind(reaction: fn (): never => throw ValidationException::withMessages(['letter' => 'Not ready']));
    $letter = Letter::factory()->ofType('recording')->create();

    expect(fn (): Letter => assignNumber($letter))->toThrow(ValidationException::class, 'Not ready');

    $type->reaction = null;

    expect($letter->reference_number)->toBeNull()
        ->and($letter->sequence_number)->toBeNull()
        ->and($letter->isDirty())->toBeFalse()
        ->and($letter->fresh()?->reference_number)->toBeNull()
        ->and(assignNumber(Letter::factory()->ofType('recording')->create())->reference_number)->toBe('N/1');
});

test('a change that the numbered hook makes to the source stays, and the caller sees it', function (): void {
    RecordingNoticeLetter::bind(reaction: fn (Letter $letter, Model $source): bool => $source->update(['name' => 'Numbered']));
    $letter = Letter::factory()->ofType('recording')->create();
    $source = $letter->source;

    assignNumber($letter);

    expect($source?->getAttribute('name'))->toBe('Numbered')
        ->and($source?->fresh()?->getAttribute('name'))->toBe('Numbered');
});

test('a change that the numbered hook makes to the source rolls back when the hook throws after it', function (): void {
    RecordingNoticeLetter::bind(reaction: function (Letter $letter, Model $source): void {
        $source->update(['name' => 'Numbered']);

        throw new RuntimeException('Stop');
    });
    $letter = Letter::factory()->ofType('recording')->create();
    $name = $letter->source?->getAttribute('name');

    expect(fn (): Letter => assignNumber($letter))->toThrow(RuntimeException::class, 'Stop');
    expect($letter->source?->fresh()?->getAttribute('name'))->toBe($name);
});

test('a letter whose source no longer exists is refused, gets no number and does not move the sequence', function (): void {
    $type = RecordingNoticeLetter::bind();
    $letter = Letter::factory()->ofType('recording')->create();
    Organization::query()->whereKey($letter->source_id)->forceDelete();

    expect(fn (): Letter => assignNumber($letter))->toThrow(LogicException::class, "The source of letter [{$letter->id}] no longer exists.");

    expect($letter->reference_number)->toBeNull()
        ->and($letter->sequence_number)->toBeNull()
        ->and($letter->fresh()?->reference_number)->toBeNull()
        ->and($type->calls)->toBeEmpty()
        ->and(assignNumber(Letter::factory()->ofType('recording')->create())->reference_number)->toBe('N/1');
});
