<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Letter\Actions\Letter\AssignReferenceNumber;
use App\Domain\Shared\Letter\Actions\Letter\SaveLetter;
use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\Shared\Letter\Support\PrintDetails;
use App\Domain\Shared\Media\Enums\MediaCollection;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Livewire\Components\FileUpload;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Fixtures\Support\ActionOnlyNoticeLetter;
use Tests\Fixtures\Support\ExtraNoticeLetter;
use Tests\Fixtures\Support\LabelledFieldsNoticeLetter;
use Tests\Fixtures\Support\NoticeLetter;
use Tests\Fixtures\Support\NumberedNoticeLetter;
use Tests\Fixtures\Support\OverrideNoticeLetter;
use Tests\Fixtures\Support\RecordingNoticeLetter;
use Tests\Fixtures\Support\RestrictedNoticeLetter;
use Tests\Fixtures\Support\SignedNoticeLetter;
use Tests\Fixtures\Support\SilentNoticeLetter;
use Tests\Fixtures\Support\TableNoticeLetter;

beforeEach(function (): void {
    Storage::fake('media');
    config(['system.letters.types' => [
        'notice' => NoticeLetter::class,
        'signed' => SignedNoticeLetter::class,
        'silent' => SilentNoticeLetter::class,
        'restricted' => RestrictedNoticeLetter::class,
        'extra' => ExtraNoticeLetter::class,
        'numbered' => NumberedNoticeLetter::class,
        'override' => OverrideNoticeLetter::class,
        'labelled' => LabelledFieldsNoticeLetter::class,
        'recording' => RecordingNoticeLetter::class,
        'action_only' => ActionOnlyNoticeLetter::class,
        'table' => TableNoticeLetter::class,
    ]]);
    $this->organization = Organization::factory()->create();
    $this->printer = User::factory()->create();
    Profile::factory()->for($this->organization)->for($this->printer)->create();
});

function signerWithPosition(?string $position = 'Clerk'): User
{
    $user = User::factory()->create();

    if ($position === null) {
        Profile::factory()->for($user)->create();

        return $user;
    }

    $position = Position::factory()->create(['name' => $position]);
    Profile::factory()->for($position->organization)->for($position)->for($user)->create();

    return $user;
}

function details(?User $signer = null, bool $withLetterhead = false, bool $computerSigned = false): PrintDetails
{
    return new PrintDetails('REF/1', null, CarbonImmutable::parse('2026-03-04'), $signer, [new CarbonCopy('Finance')], $withLetterhead, $computerSigned);
}

function numberDetails(?string $referenceNumber = null, ?int $sequenceNumber = null, ?User $signer = null): PrintDetails
{
    return new PrintDetails($referenceNumber, $sequenceNumber, null, $signer, [], false, false);
}

function saveLetter(string $type, PrintDetails $details, array $extra = [], ?Letter $letter = null): Letter
{
    return SaveLetter::make()->execute($letter ?? new Letter, LetterTypes::find($type), test()->organization, test()->printer, $details, $extra);
}

function extraUpload(): TemporaryUploadedFile
{
    $item = Livewire::test(FileUpload::class, ['fileRules' => ['image']])->set('uploads', UploadedFile::fake()->image('stamp.png', 100, 100))->get('items')[0];

    return TemporaryUploadedFile::unserializeFromLivewireRequest($item['upload']);
}

test('saving keeps the source, the type, the reference number, the date, and the carbon copies', function (): void {
    $letter = saveLetter('notice', details())->fresh();

    expect($letter->source->is($this->organization))->toBeTrue()
        ->and($letter->type)->toBe('notice')
        ->and($letter->reference_number)->toBe('REF/1')
        ->and($letter->date?->toDateString())->toBe('2026-03-04')
        ->and($letter->carbon_copies)->toEqual([new CarbonCopy('Finance')]);
});

test('a signer makes one sign action', function (): void {
    $signer = signerWithPosition();

    $letter = saveLetter('notice', details($signer));

    expect($letter->actions()->ofName(Act::Sign)->count())->toBe(1)
        ->and($letter->signature?->actor?->is($signer))->toBeTrue();
});

test('a new signer replaces the actor of the one sign action', function (): void {
    $letter = saveLetter('notice', details(signerWithPosition()));
    $other = signerWithPosition('Manager');

    saveLetter('notice', details($other), letter: $letter);

    expect($letter->actions()->ofName(Act::Sign)->count())->toBe(1)
        ->and($letter->fresh()->signature?->actor?->is($other))->toBeTrue();
});

test('no signer deletes the sign action', function (): void {
    $letter = saveLetter('notice', details(signerWithPosition()));

    saveLetter('notice', details(), letter: $letter);

    expect($letter->actions()->ofName(Act::Sign)->count())->toBe(0);
});

test('a signer without a position is refused', function (): void {
    expect(fn (): Letter => saveLetter('notice', details(signerWithPosition(null))))
        ->toThrow(ValidationException::class);
    expect(Letter::query()->count())->toBe(0);
});

test('the unchanged signer who lost the position passes', function (): void {
    $signer = signerWithPosition();
    $letter = saveLetter('notice', details($signer));
    Profile::factory()->for($signer)->create();

    saveLetter('notice', details($signer->fresh()), letter: $letter);

    expect($letter->fresh()->signature?->actor?->is($signer))->toBeTrue();
});

test('a signer with the id of an actor of another type is not the unchanged signer', function (): void {
    $signer = signerWithPosition(null);
    $letter = saveLetter('notice', details(signerWithPosition()));
    $letter->signature?->forceFill(['actor_type' => 'organization', 'actor_id' => $signer->id])->save();

    expect(fn (): Letter => saveLetter('notice', details($signer), letter: $letter->fresh()))
        ->toThrow(ValidationException::class);
});

test('changing to a signer without a position is still refused', function (): void {
    $letter = saveLetter('notice', details(signerWithPosition()));

    expect(fn (): Letter => saveLetter('notice', details(signerWithPosition(null)), letter: $letter))
        ->toThrow(ValidationException::class);
});

test('a letter type that requires a signer refuses no signer', function (): void {
    expect(fn (): Letter => saveLetter('signed', details()))->toThrow(ValidationException::class);
    expect(Letter::query()->count())->toBe(0);
});

test('a letter type that hides the signer refuses a signer', function (): void {
    expect(fn (): Letter => saveLetter('silent', details(signerWithPosition())))->toThrow(LogicException::class);
});

test('computer signed forces the letterhead', function (): void {
    $letter = saveLetter('notice', details(withLetterhead: false, computerSigned: true));

    expect($letter->fresh()->with_letterhead)->toBeTrue()
        ->and($letter->fresh()->computer_signed)->toBeTrue();
});

test('a letter type that is not allowed for the user is refused', function (): void {
    expect(fn (): Letter => saveLetter('restricted', details()))->toThrow(LogicException::class);
    expect(Letter::query()->count())->toBe(0);
});

test('the app saves a letter of a type that users cannot create by hand', function (): void {
    $letter = saveLetter('action_only', details());

    saveLetter('action_only', numberDetails('REF/2'), letter: $letter);

    expect($letter->fresh()->type)->toBe('action_only')
        ->and($letter->fresh()->reference_number)->toBe('REF/2');
});

test('a source that does not fit the letter type is refused', function (): void {
    expect(fn (): Letter => SaveLetter::make()->execute(new Letter, LetterTypes::find('notice'), $this->printer, $this->printer, details(), []))
        ->toThrow(LogicException::class, 'The source is not a source of the letter type [notice].');

    expect(Letter::query()->count())->toBe(0);
});

test('the type of a saved letter cannot change', function (): void {
    $letter = saveLetter('notice', details());

    expect(fn (): Letter => saveLetter('numbered', numberDetails(), [], $letter))
        ->toThrow(LogicException::class, 'The type of a saved letter cannot change.');

    expect($letter->fresh()?->type)->toBe('notice');
});

test('the source of a saved letter cannot change', function (): void {
    $letter = saveLetter('notice', details());
    $other = Organization::factory()->create();

    expect(fn (): Letter => SaveLetter::make()->execute($letter, LetterTypes::find('notice'), $other, $this->printer, details(), []))
        ->toThrow(LogicException::class, 'The source of a saved letter cannot change.');

    expect($letter->fresh()?->source?->is($this->organization))->toBeTrue();
});

test('bad extra values are refused and nothing is saved', function (): void {
    expect(fn (): Letter => saveLetter('extra', details(), ['remark' => ['not text']]))->toThrow(ValidationException::class);
    expect(Letter::query()->count())->toBe(0);
});

test('the image cleanup compares the images only with uuid values', function (): void {
    $bindings = collect();
    DB::listen(fn (QueryExecuted $query) => str_contains($query->sql, '"collection_name" = ?') ? $bindings->push(...$query->bindings) : null);

    saveLetter('extra', details(), ['remark' => 'Urgent']);

    expect($bindings)->not->toBeEmpty()
        ->and($bindings->all())->not->toContain('Urgent');
});

test('extra values are kept', function (): void {
    $letter = saveLetter('extra', details(), ['remark' => 'Urgent']);

    expect($letter->fresh()->extra)->toBe(['remark' => 'Urgent', 'stamp' => null]);
});

test('an extra image is stored in the letter images collection and its uuid is kept', function (): void {
    $letter = saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()])->fresh();

    $media = $letter->getMedia(MediaCollection::LetterImages);

    expect($media)->toHaveCount(1)
        ->and($letter->extra['stamp'])->toBe($media->first()?->uuid);
});

test('an extra image that is kept by uuid is not stored twice', function (): void {
    $letter = saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()])->fresh();
    $uuid = $letter->extra['stamp'];

    saveLetter('extra', details(), ['remark' => 'Changed', 'stamp' => $uuid], $letter);

    expect($letter->fresh()->getMedia(MediaCollection::LetterImages))->toHaveCount(1)
        ->and($letter->fresh()->extra['stamp'])->toBe($uuid);
});

test('a refused save leaves no stored image and keeps the upload for a retry', function (): void {
    saveLetter('extra', numberDetails('REF/1'), ['remark' => 'First']);
    $upload = extraUpload();

    expect(fn (): Letter => saveLetter('extra', numberDetails('REF/1'), ['remark' => 'Urgent', 'stamp' => $upload], new Letter))->toThrow(ValidationException::class);
    expect(Storage::disk('media')->allFiles())->toBeEmpty()
        ->and($upload->exists())->toBeTrue();

    $media = saveLetter('extra', numberDetails('REF/2'), ['remark' => 'Urgent', 'stamp' => $upload], new Letter)->fresh()->getMedia(MediaCollection::LetterImages);

    expect($media)->toHaveCount(1)
        ->and(Storage::disk('media')->allFiles())->toContain("{$media->first()->id}/stamp.png")
        ->each->toStartWith("{$media->first()->id}/");
});

test('a saved letter deletes the upload of its extra image after the commit', function (): void {
    $upload = extraUpload();

    saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => $upload]);

    expect($upload->exists())->toBeFalse();
});

test('a save that an outer transaction rolls back keeps the upload', function (): void {
    $upload = extraUpload();

    expect(fn (): mixed => DB::transaction(function () use ($upload): void {
        saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => $upload]);

        throw new RuntimeException('A later step failed.');
    }))->toThrow(RuntimeException::class);

    expect($upload->exists())->toBeTrue();
});

test('a replaced extra image is deleted with its file', function (): void {
    $letter = saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()])->fresh();
    $old = $letter->getMedia(MediaCollection::LetterImages)->sole();

    saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()], $letter);

    $media = $letter->fresh()->getMedia(MediaCollection::LetterImages)->sole();
    expect($media->uuid)->not->toBe($old->uuid)
        ->and(Storage::disk('media')->allFiles())->each->toStartWith("{$media->id}/");
});

test('a removed extra image is deleted with its file', function (): void {
    $letter = saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()])->fresh();

    saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => null], $letter);

    expect($letter->fresh()->getMedia(MediaCollection::LetterImages))->toBeEmpty()
        ->and(Storage::disk('media')->allFiles())->toBeEmpty();
});

test('a failed cleanup query after the commit is reported and keeps the save', function (): void {
    Exceptions::fake();
    $letter = saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()])->fresh();
    $old = $letter->getMedia(MediaCollection::LetterImages)->sole();
    Media::retrieved(function (Media $media) use ($old): void {
        throw_if($media->is($old), RuntimeException::class, 'The cleanup query failed.');
    });

    $saved = saveLetter('extra', details(), ['remark' => 'Changed', 'stamp' => extraUpload()], $letter);

    expect($saved->exists)->toBeTrue()
        ->and($letter->fresh()->extra['remark'])->toBe('Changed');
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The cleanup query failed.');
});

test('a refused save keeps the extra image it would replace', function (): void {
    saveLetter('extra', numberDetails('REF/1'), ['remark' => 'First']);
    $letter = saveLetter('extra', numberDetails('REF/2'), ['remark' => 'Urgent', 'stamp' => extraUpload()])->fresh();
    $old = $letter->getMedia(MediaCollection::LetterImages)->sole();

    expect(fn (): Letter => saveLetter('extra', numberDetails('REF/1'), ['remark' => 'Urgent', 'stamp' => extraUpload()], $letter))->toThrow(ValidationException::class);

    expect($letter->fresh()->getMedia(MediaCollection::LetterImages)->sole()->uuid)->toBe($old->uuid)
        ->and(Storage::disk('media')->allFiles())->toContain("{$old->id}/stamp.png")
        ->each->toStartWith("{$old->id}/");
});

test('a failed image cleanup is reported and the refusal is thrown', function (): void {
    Exceptions::fake();
    app()->instance(Filesystem::class, new class(resolve(Factory::class)) extends Filesystem
    {
        public function removeAllFiles(Media $media): void
        {
            throw new RuntimeException('The cleanup failed.');
        }
    });
    saveLetter('extra', numberDetails('REF/1'), ['remark' => 'First']);

    expect(fn (): Letter => saveLetter('extra', numberDetails('REF/1'), ['remark' => 'Urgent', 'stamp' => extraUpload()]))->toThrow(ValidationException::class);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The cleanup failed.');
});

test('a typed reference number keeps the sequence key of the printer organization', function (): void {
    expect(saveLetter('notice', numberDetails('REF/1'))->fresh()?->sequence_key)->toBe("notice:{$this->organization->id}");
});

test('a typed duplicate reference number is refused', function (): void {
    saveLetter('notice', numberDetails('REF/1'));

    expect(fn (): Letter => saveLetter('notice', numberDetails('REF/1')))->toThrow(ValidationException::class);
    expect(Letter::query()->count())->toBe(1);
});

test('a typed reference number of a deleted letter is refused', function (): void {
    saveLetter('notice', numberDetails('REF/1'))->delete();

    expect(fn (): Letter => saveLetter('notice', numberDetails('REF/1')))->toThrow(ValidationException::class);
});

test('the same typed reference number in another sequence passes', function (): void {
    saveLetter('notice', numberDetails('REF/1'));
    $signer = signerWithPosition();

    $letter = saveLetter('notice', numberDetails('REF/1', signer: $signer));

    expect($letter->fresh()?->sequence_key)->toBe("notice:{$signer->profile?->organization_id}")
        ->and($letter->fresh()?->reference_number)->toBe('REF/1');
});

test('a letter keeps its own typed reference number when saved again', function (): void {
    $letter = saveLetter('notice', numberDetails('REF/1'));

    expect(saveLetter('notice', numberDetails('REF/1'), letter: $letter)->reference_number)->toBe('REF/1');
});

test('the sequence key does not change after the letter has a reference number', function (): void {
    $letter = saveLetter('notice', numberDetails('REF/1'));
    $signer = signerWithPosition();

    saveLetter('notice', numberDetails('REF/2', signer: $signer), letter: $letter);

    expect($letter->fresh()?->sequence_key)->toBe("notice:{$this->organization->id}")
        ->and($letter->fresh()?->reference_number)->toBe('REF/2');
});

test('a unique index error becomes a validation error', function (): void {
    saveLetter('notice', numberDetails('REF/1'));
    $letter = saveLetter('notice', numberDetails('REF/2'));
    Letter::saving(function (Letter $saving): void {
        if ($saving->reference_number === 'REF/3') {
            Letter::query()->whereKeyNot($saving->id)->update(['reference_number' => 'REF/3']);
        }
    });

    expect(fn (): Letter => saveLetter('notice', numberDetails('REF/3'), letter: $letter))->toThrow(ValidationException::class);
});

test('automatic numbering ignores a typed reference number', function (): void {
    expect(saveLetter('numbered', numberDetails('REF/1'))->fresh()?->reference_number)->toBeNull();
});

test('an override number is formatted by the letter type', function (): void {
    $letter = saveLetter('override', numberDetails(sequenceNumber: 7))->fresh();

    expect($letter?->reference_number)->toBe('N/7')
        ->and($letter?->sequence_number)->toBe(7)
        ->and($letter?->sequence_cycle)->toBeNull();
});

test('an override number above the counter is skipped by the counter', function (): void {
    saveLetter('override', numberDetails(sequenceNumber: 2));

    $first = AssignReferenceNumber::make()->execute(saveLetter('override', numberDetails()), $this->printer);
    $second = AssignReferenceNumber::make()->execute(saveLetter('override', numberDetails()), $this->printer);

    expect([$first->reference_number, $second->reference_number])->toBe(['N/1', 'N/3']);
});

test('an override number at or below the counter is accepted when no letter has it', function (): void {
    AssignReferenceNumber::make()->execute(saveLetter('override', numberDetails()), $this->printer);
    AssignReferenceNumber::make()->execute(saveLetter('override', numberDetails()), $this->printer)->forceDelete();

    expect(saveLetter('override', numberDetails(sequenceNumber: 2))->fresh()?->reference_number)->toBe('N/2');
});

test('an override number that a letter has is refused', function (): void {
    AssignReferenceNumber::make()->execute(saveLetter('override', numberDetails()), $this->printer);

    expect(fn (): Letter => saveLetter('override', numberDetails(sequenceNumber: 1)))->toThrow(ValidationException::class);
});

test('a save that an outer transaction rolls back leaves no stored image and no letter', function (): void {
    expect(fn (): mixed => DB::transaction(function (): void {
        saveLetter('extra', details(), ['remark' => 'Urgent', 'stamp' => extraUpload()]);

        throw new RuntimeException('A later step failed.');
    }))->toThrow(RuntimeException::class);

    expect(Storage::disk('media')->allFiles())->toBeEmpty()
        ->and(Letter::query()->count())->toBe(0);
});

test('two saves by one action that an outer transaction rolls back leave no stored image and the saved letter as it was', function (): void {
    $letter = saveLetter('extra', details(), ['remark' => 'First'])->fresh();
    $action = SaveLetter::make();

    expect(fn (): mixed => DB::transaction(function () use ($action, $letter): void {
        $action->execute($letter, LetterTypes::find('extra'), test()->organization, test()->printer, details(), ['remark' => 'Second', 'stamp' => extraUpload()]);
        $action->execute($letter, LetterTypes::find('extra'), test()->organization, test()->printer, details(), ['remark' => 'Third', 'stamp' => extraUpload()]);

        throw new RuntimeException('A later step failed.');
    }))->toThrow(RuntimeException::class);

    expect(Storage::disk('media')->allFiles())->toBeEmpty()
        ->and($letter->fresh()?->extra['remark'])->toBe('First');
});

test('an override number below 1 is refused', function (): void {
    expect(fn (): Letter => saveLetter('override', numberDetails(sequenceNumber: 0)))->toThrow(ValidationException::class);
    expect(Letter::query()->count())->toBe(0);
});

test('clearing a typed reference number clears the sequence key', function (): void {
    $letter = saveLetter('notice', numberDetails('REF/1'));

    saveLetter('notice', numberDetails(), letter: $letter);

    expect($letter->fresh()?->reference_number)->toBeNull()
        ->and($letter->fresh()?->sequence_key)->toBeNull();
});

function labelledSaveErrors(): array
{
    try {
        saveLetter('labelled', details(), ['lines' => [['amount' => 5]]]);
    } catch (ValidationException $validationException) {
        return $validationException->errors();
    }

    throw new RuntimeException('The save was not refused.');
}

test('a missing extra field is named by its label in the message', function (): void {
    expect(labelledSaveErrors()['remark'])->toBe(['The remark for the office field is required.']);

    app()->setLocale('ms');

    expect(labelledSaveErrors()['remark'])->toBe(['Medan remark for the office diperlukan.']);
});

test('a typed reference number at a save calls the numbered hook once with the stored number, the source and the user', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::Manual);

    $letter = saveLetter('recording', numberDetails('REF/1'));

    expect($type->calls)->toHaveCount(1)
        ->and($type->calls[0]['letter'])->toBe($letter)
        ->and($type->calls[0]['reference'])->toBe('REF/1')
        ->and($type->calls[0]['stored'])->toBe('REF/1')
        ->and($type->calls[0]['source'])->toBe($this->organization)
        ->and($type->calls[0]['printer'])->toBe($this->printer);
});

test('a second save and a changed reference number do not call the numbered hook', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::Manual);
    $letter = saveLetter('recording', numberDetails('REF/1'));

    saveLetter('recording', numberDetails('REF/1'), letter: $letter);
    saveLetter('recording', numberDetails('REF/2'), letter: $letter);

    expect($type->calls)->toHaveCount(1);
});

test('a cleared reference number does not call the numbered hook, and the next reference number calls it again', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::Manual);
    $letter = saveLetter('recording', numberDetails('REF/1'));

    saveLetter('recording', numberDetails(), letter: $letter);

    expect($type->calls)->toHaveCount(1);

    saveLetter('recording', numberDetails('REF/3'), letter: $letter);

    expect($type->calls)->toHaveCount(2)
        ->and($type->calls[1]['reference'])->toBe('REF/3');
});

test('a save without a reference number does not call the numbered hook', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::AutomaticWithOverride);

    saveLetter('recording', numberDetails());

    expect($type->calls)->toBeEmpty();
});

test('an override number at a save calls the numbered hook, and the later print does not', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::AutomaticWithOverride);

    $letter = saveLetter('recording', numberDetails(sequenceNumber: 7));
    AssignReferenceNumber::make()->execute($letter, $this->printer);

    expect($type->calls)->toHaveCount(1)
        ->and($type->calls[0]['reference'])->toBe('N/7')
        ->and($type->calls[0]['stored'])->toBe('N/7');
});

test('a throw in the numbered hook at a save stores no new letter', function (): void {
    RecordingNoticeLetter::bind(NumberingMode::Manual, fn (): never => throw ValidationException::withMessages(['letter' => 'Not ready']));

    expect(fn (): Letter => saveLetter('recording', numberDetails('REF/1')))->toThrow(ValidationException::class, 'Not ready');
    expect(Letter::query()->count())->toBe(0);
});

test('a throw in the numbered hook at a save keeps the saved letter unchanged', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::Manual);
    $letter = saveLetter('recording', new PrintDetails(null, null, CarbonImmutable::parse('2026-03-04'), null, [new CarbonCopy('Finance')], false, false));
    $type->reaction = fn (): never => throw ValidationException::withMessages(['letter' => 'Not ready']);

    expect(fn (): Letter => saveLetter('recording', new PrintDetails('REF/2', null, CarbonImmutable::parse('2026-05-05'), null, [new CarbonCopy('Legal')], true, false), letter: $letter))
        ->toThrow(ValidationException::class, 'Not ready');

    $saved = $letter->fresh();
    expect($saved?->reference_number)->toBeNull()
        ->and($saved?->date?->toDateString())->toBe('2026-03-04')
        ->and($saved?->carbon_copies)->toEqual([new CarbonCopy('Finance')])
        ->and($saved?->with_letterhead)->toBeFalse();
});

test('a changed override number does not call the numbered hook again', function (): void {
    $type = RecordingNoticeLetter::bind(NumberingMode::AutomaticWithOverride);
    $letter = saveLetter('recording', numberDetails(sequenceNumber: 7));

    saveLetter('recording', numberDetails(sequenceNumber: 8), letter: $letter);

    expect($type->calls)->toHaveCount(1)
        ->and($type->calls[0]['reference'])->toBe('N/7')
        ->and($letter->fresh()?->reference_number)->toBe('N/8');
});

test('a save stores the table rows in the order of the input, also in a table inside a group', function (): void {
    $extra = [
        'lines' => [['detail' => ['note' => 'First']], ['detail' => null]],
        'box' => ['rows' => [['detail' => ['note' => 'First']], ['detail' => null]]],
    ];

    $letter = saveLetter('table', details(), $extra);

    expect($letter->refresh()->extra)->toBe($extra)
        ->and(json_decode((string) $letter->getRawOriginal('extra'), true, flags: JSON_THROW_ON_ERROR))->toBe($extra);
});

test('an error in a table row names the index of the input row', function (): void {
    $extra = ['lines' => [['detail' => ['note' => 'First']], ['detail' => ['note' => str_repeat('a', 300)]]], 'box' => null];

    expect(fn (): Letter => saveLetter('table', details(), $extra))->toThrow(function (ValidationException $exception): void {
        expect(array_keys($exception->errors()))->toBe(['lines.1.detail.note']);
    });
});
