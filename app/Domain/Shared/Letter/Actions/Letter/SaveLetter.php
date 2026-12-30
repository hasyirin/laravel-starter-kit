<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Actions\Letter;

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Letter\Concerns\StoresLetterImages;
use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\Shared\Letter\Support\PrintDetails;
use App\Domain\Shared\Letter\Support\ReferenceSequence;
use App\Domain\Shared\Media\Enums\MediaCollection;
use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SaveLetter
{
    use Actionable;
    use StoresLetterImages;

    /**
     * @param  array<string, mixed>  $extra
     */
    public function execute(Letter $letter, LetterType $type, Model $source, User $user, PrintDetails $details, array $extra): Letter
    {
        $key = LetterTypes::keyOf($type);

        throw_unless($type->allowedFor($user), LogicException::class, "The letter type [{$key}] is not allowed for this user.");
        throw_unless($source instanceof ($type->source()), LogicException::class, "The source is not a source of the letter type [{$key}].");
        throw_if($letter->exists && $letter->getRawOriginal('type') !== $key, LogicException::class, 'The type of a saved letter cannot change.');
        throw_if($letter->exists && $this->sourceChanged($letter, $source), LogicException::class, 'The source of a saved letter cannot change.');

        $this->checkSigner($letter, $type, $key, $details->signer);

        $fields = $type->extraFields();

        $validated = validator($extra, Field::rules($fields, [$letter]), attributes: Field::attributes($fields))->validate();

        validator(['sequence_number' => $details->sequenceNumber], ['sequence_number' => ['nullable', 'integer', 'min:1']])->validate();

        return $letter->getConnection()->transaction(fn (): Letter => $this->save(
            letter: $letter,
            type: $type,
            key: $key,
            source: $source,
            user: $user,
            details: $details,
            validated: $validated,
        ));
    }

    /**
     * @param  array<array-key, mixed>  $validated
     */
    private function save(Letter $letter, LetterType $type, string $key, Model $source, User $user, PrintDetails $details, array $validated): Letter
    {
        $unnumbered = $letter->getRawOriginal('reference_number') === null;

        $letter->type = $key;
        $letter->source()->associate($source);
        $letter->date = $details->date;
        $letter->carbon_copies = $details->carbonCopies;
        $letter->computer_signed = $details->computerSigned;
        $letter->with_letterhead = $details->withLetterhead || $details->computerSigned;
        $letter->save();

        $letter->extra = $this->storeImages($letter, MediaCollection::LetterImages, $type->extraFields(), $validated);
        $letter->save();
        $letter->getConnection()->afterCommit(fn () => rescue(fn () => $this->removeUnusedImages($letter)));

        $letter->getConnection()->afterCommit(fn () => collect($validated)->flatten()
            ->filter(fn (mixed $value): bool => $value instanceof TemporaryUploadedFile)
            ->each(fn (TemporaryUploadedFile $upload) => rescue(fn () => $upload->delete())));

        $this->syncSigner($letter, $details->signer);

        $this->number($letter, $type, $user, $details);

        if ($unnumbered && $letter->reference_number !== null) {
            $type->numbered($letter, $source, $user);
        }

        return $letter;
    }

    private function sourceChanged(Letter $letter, Model $source): bool
    {
        return $letter->getRawOriginal('source_type') !== $source->getMorphClass()
            || (string) $letter->getRawOriginal('source_id') !== (string) $source->getKey();
    }

    private function removeUnusedImages(Letter $letter): void
    {
        $letter->media()
            ->where('collection_name', MediaCollection::LetterImages->value)
            ->whereNotIn('uuid', collect($letter->extra)->flatten()->filter(fn (mixed $value): bool => is_string($value) && str($value)->isUuid()))
            ->get()
            ->each(fn (Media $media) => rescue(fn () => $media->delete()));
    }

    private function number(Letter $letter, LetterType $type, User $printer, PrintDetails $details): void
    {
        $mode = $type->numbering();
        $letter->unsetRelation('signature');

        if ($mode === NumberingMode::Automatic) {
            return;
        }

        if ($mode === NumberingMode::Manual) {
            $this->storeTyped($letter, $type, $printer, $details->referenceNumber);

            return;
        }

        $number = $details->sequenceNumber;

        if ($number === null || $number === $letter->sequence_number) {
            return;
        }

        $sequenceKey = $letter->sequence_key ?? ReferenceSequence::key($type->sequenceKey($letter, $printer));
        $letter->sequence_key = $sequenceKey;
        $reference = $type->reference($number, $letter);
        $this->checkTaken($letter, $reference);

        ReferenceSequence::for($type, $sequenceKey)->reserve($number);

        $letter->sequence_number = $number;
        $letter->sequence_cycle = null;
        $this->storeReference($letter, $reference);
    }

    private function storeTyped(Letter $letter, LetterType $type, User $printer, ?string $reference): void
    {
        if ($reference === null) {
            $letter->reference_number = null;

            if ($letter->sequence_number === null) {
                $letter->sequence_key = null;
            }

            $letter->save();

            return;
        }

        $letter->sequence_key ??= ReferenceSequence::key($type->sequenceKey($letter, $printer));
        $this->checkTaken($letter, $reference);
        $this->storeReference($letter, $reference);
    }

    private function checkTaken(Letter $letter, string $reference): void
    {
        $taken = Letter::withTrashed()
            ->whereKeyNot($letter->id)
            ->where('sequence_key', $letter->sequence_key)
            ->where('reference_number', $reference)
            ->exists();

        throw_if($taken, $this->takenError());
    }

    private function storeReference(Letter $letter, string $reference): void
    {
        $letter->reference_number = $reference;

        try {
            $letter->save();
        } catch (UniqueConstraintViolationException) {
            throw $this->takenError();
        }
    }

    private function takenError(): ValidationException
    {
        return ValidationException::withMessages(['reference_number' => __('letters/letters.reference_number_taken')]);
    }

    private function checkSigner(Letter $letter, LetterType $type, string $key, ?User $signer): void
    {
        throw_if($signer instanceof User && $type->signer() === SignerRequirement::Hidden, LogicException::class, "The letter type [{$key}] has no signer.");

        if (! $signer instanceof User) {
            throw_if($type->signer() === SignerRequirement::Required, ValidationException::withMessages(['signer' => __('letters/letters.signer_required')]));

            return;
        }

        if ($letter->exists && $letter->signature?->actor?->is($signer)) {
            return;
        }

        throw_if($signer->profile?->position_id === null, ValidationException::withMessages(['signer' => __('letters/letters.signer_without_position')]));
    }

    private function syncSigner(Letter $letter, ?User $signer): void
    {
        if ($signer instanceof User) {
            $letter->act(Act::Sign, $signer);

            return;
        }

        $letter->action(Act::Sign)?->delete();
    }
}
