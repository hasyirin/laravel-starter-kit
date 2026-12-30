<?php

declare(strict_types=1);

namespace App\Livewire\Forms\Shared;

use App\Domain\Shared\Letter\Actions\Letter\SaveLetter;
use App\Domain\Shared\Letter\Enums\FieldType;
use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\Shared\Letter\Support\PrintDetails;
use App\Domain\User\Models\User;
use App\Livewire\Concerns\HandlesLetterFields;
use App\Livewire\Form;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

class LetterForm extends Form
{
    use HandlesLetterFields;

    private const array PARTS = ['type', 'reference_number', 'sequence_number', 'date', 'signer', 'carbon_copies', 'with_letterhead', 'computer_signed', 'extra'];

    private const array PRINT_PARTS = ['signer', 'carbon_copies', 'with_letterhead', 'computer_signed'];

    #[Locked]
    public Model $source;

    #[Locked]
    public Letter $letter;

    public string $type = '';

    public string $reference_number = '';

    public ?int $sequence_number = null;

    public ?CarbonImmutable $date = null;

    public ?int $signer_id = null;

    /** @var list<array{kind: string, target: int|string|null, text: string}> */
    public array $carbon_copies = [];

    public bool $with_letterhead = false;

    public bool $computer_signed = false;

    /** @var array<string, mixed> */
    public array $extra = [];

    public function set(Model $source, Letter $letter): static
    {
        $this->source = $source;
        $this->letter = $letter;
        $this->type = $letter->exists ? $letter->type : $this->onlyType();
        $this->reference_number = '';
        $this->sequence_number = null;
        $this->date = null;
        $this->signer_id = null;
        $this->carbon_copies = [];
        $this->with_letterhead = false;
        $this->computer_signed = false;
        $this->extra = $this->savedExtra();

        foreach (['reference_number', 'sequence_number', 'date', 'signer', 'carbon_copies', 'with_letterhead', 'computer_signed'] as $part) {
            $this->keepSaved($part);
        }

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $signerRules = $this->editable('signer') ? ['nullable', 'integer', Rule::in(array_keys($this->signers()))] : [];

        return [
            'type' => ['required', Rule::in(array_keys($this->types()))],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'sequence_number' => ['nullable', 'integer', 'min:1'],
            'date' => ['nullable', 'date'],
            'signer_id' => $signerRules,
            ...$this->copyRowRules($this->editable('carbon_copies')),
            'with_letterhead' => ['boolean'],
            'computer_signed' => ['boolean'],
        ];
    }

    public function letterType(): ?LetterType
    {
        return LetterTypes::tryFind($this->type);
    }

    /**
     * @return array<string, LetterType>
     */
    public function types(): array
    {
        return collect(LetterTypes::forSource($this->source))
            ->filter(fn (LetterType $type, string $key): bool => $this->typeOffered($type, $key))
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function signers(): array
    {
        return $this->signerOptions($this->letterType(), $this->source);
    }

    public function chooseType(): void
    {
        if ($this->letter->exists) {
            return;
        }

        $this->extra = $this->savedExtra();
        $this->signer_id = null;
        $this->with_letterhead = false;
        $this->computer_signed = false;
    }

    public function chooseComputerSigned(): void
    {
        if ($this->computer_signed) {
            $this->with_letterhead = true;
        }
    }

    public function editable(string $part): bool
    {
        $type = $this->letterType();

        if ($part === 'type') {
            return ! $this->letter->exists && ! in_array('type', $type?->lockedFields() ?? [], true);
        }

        if (! $type instanceof LetterType || in_array($part, $type->lockedFields(), true) || ! $this->offered($type, $part)) {
            return false;
        }

        if (! $this->letter->exists) {
            return ! in_array($part, self::PRINT_PARTS, true) || $this->can($type->sourceAbility('print'), $this->source);
        }

        return $this->can(in_array($part, self::PRINT_PARTS, true) ? 'print' : 'update', $this->letter);
    }

    /**
     * @return list<Model>
     */
    protected function mediaOwners(): array
    {
        return [$this->letter];
    }

    private function onlyType(): string
    {
        $types = array_keys($this->types());

        return count($types) === 1 ? $types[0] : '';
    }

    private function typeOffered(LetterType $type, string $key): bool
    {
        if (! $type->allowedFor($this->printer())) {
            return false;
        }

        if ($this->letter->exists) {
            return true;
        }

        return $type->creatableByHand() && $this->can('create', $this->newLetter($key));
    }

    private function offered(LetterType $type, string $part): bool
    {
        return match ($part) {
            'reference_number' => $type->numbering() === NumberingMode::Manual,
            'sequence_number' => $type->numbering() === NumberingMode::AutomaticWithOverride,
            'signer' => $type->signer() !== SignerRequirement::Hidden,
            'carbon_copies' => $type->offersCarbonCopies(),
            'with_letterhead' => $type->offersLetterhead(),
            'computer_signed' => $type->offersComputerSigned(),
            'extra' => $type->extraFields() !== [],
            default => true,
        };
    }

    private function keepSaved(string $part): void
    {
        match ($part) {
            'type' => $this->type = $this->letter->exists ? $this->letter->type : '',
            'reference_number' => $this->reference_number = $this->letter->reference_number ?? '',
            'sequence_number' => $this->sequence_number = $this->letter->sequence_number,
            'date' => $this->date = $this->letter->exists ? $this->letter->date : CarbonImmutable::today(config()->string('system.timezone')),
            'signer' => $this->signer_id = $this->letter->exists ? $this->letter->signature?->actor_id : null,
            'carbon_copies' => $this->carbon_copies = $this->savedCopies(),
            'with_letterhead' => $this->with_letterhead = $this->letter->with_letterhead,
            'computer_signed' => $this->computer_signed = $this->letter->computer_signed,
            default => $this->extra = $this->savedExtra(),
        };
    }

    private function keepLockedExtra(): void
    {
        $saved = $this->savedExtra();
        $savedGroups = is_array($saved['_groups'] ?? null) ? $saved['_groups'] : [];
        $groups = is_array($this->extra['_groups'] ?? null) ? $this->extra['_groups'] : [];

        foreach ($this->letterType()?->lockedFields() ?? [] as $name) {
            if (array_key_exists($name, $saved)) {
                $this->extra[$name] = $saved[$name];
            }

            if (array_key_exists($name, $savedGroups)) {
                $groups[$name] = $savedGroups[$name];
            }
        }

        if ($groups !== []) {
            $this->extra['_groups'] = $groups;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function savedExtra(): array
    {
        $type = $this->letterType();

        if (! $type instanceof LetterType) {
            return [];
        }

        if ($this->letter->exists) {
            return $this->formValues($type->extraFields(), $this->letter->extra);
        }

        if (! $this->source instanceof ($type->source()) || ! $this->typeOffered($type, $this->type)) {
            return $this->formValues($type->extraFields(), []);
        }

        return $this->formValues($type->extraFields(), $this->defaultExtra($type));
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultExtra(LetterType $type): array
    {
        $defaults = $type->extraDefaults($this->source, $this->printer());

        $given = array_values(collect($type->extraFields())
            ->filter(fn (Field $field): bool => array_key_exists($field->name, $defaults))
            ->all());

        return LetterData::from($given, $this->withoutImages($given, $defaults))->toArray();
    }

    /**
     * @param  list<Field>  $fields
     * @param  array<array-key, mixed>  $values
     * @return array<string, mixed>
     */
    private function withoutImages(array $fields, array $values): array
    {
        return collect($fields)
            ->reject(fn (Field $field): bool => $field->type === FieldType::Image)
            ->mapWithKeys(function (Field $field) use ($values): array {
                $value = $values[$field->name] ?? null;

                if ($field->type === FieldType::Group && is_array($value)) {
                    return [$field->name => $this->withoutImages($field->children, $value)];
                }

                return [$field->name => $value];
            })
            ->all();
    }

    /**
     * @return list<array{kind: string, target: int|string|null, text: string}>
     */
    private function savedCopies(): array
    {
        return $this->copyRows($this->letter->exists ? $this->letter->carbon_copies : []);
    }

    private function newLetter(string $type): Letter
    {
        return $this->source->morphMany(Letter::class, 'source')->make(['type' => $type])->setRelation('source', $this->source);
    }

    private function signer(): ?User
    {
        if (! $this->editable('signer')) {
            return $this->savedSigner();
        }

        if ($this->signer_id === null) {
            return null;
        }

        return User::query()->findOrFail($this->signer_id);
    }

    private function savedSigner(): ?User
    {
        if (! $this->letter->exists) {
            return null;
        }

        $actor = $this->letter->signature?->actor;

        return $actor instanceof User ? $actor : null;
    }

    private function details(LetterType $type): PrintDetails
    {
        $signer = $this->signer();

        return new PrintDetails(
            referenceNumber: $type->numbering() === NumberingMode::Manual && $this->reference_number !== '' ? $this->reference_number : null,
            sequenceNumber: $type->numbering() === NumberingMode::AutomaticWithOverride ? $this->sequence_number : null,
            date: $this->date,
            signer: $signer,
            carbonCopies: $this->copies(),
            withLetterhead: $this->with_letterhead,
            computerSigned: $this->computer_signed,
        );
    }

    /**
     * @return list<CarbonCopy>
     */
    private function copies(): array
    {
        if (! $this->editable('carbon_copies')) {
            return $this->letter->exists ? $this->letter->carbon_copies : [];
        }

        return $this->copiesFromRows($this->carbon_copies);
    }

    protected function errorKey(string $key): string
    {
        $referenceKey = $this->letterType()?->numbering() === NumberingMode::AutomaticWithOverride ? 'sequence_number' : 'reference_number';

        return match (true) {
            $key === 'signer' => 'signer_id',
            $key === 'reference_number' => $referenceKey,
            $key === 'sequence_number' => 'sequence_number',
            collect($this->letterType()?->extraFields())->contains('name', str($key)->before('.')->value()) => "extra.$key",
            default => $referenceKey,
        };
    }

    public function save(): Letter
    {
        foreach (self::PARTS as $part) {
            if (! $this->editable($part)) {
                $this->keepSaved($part);
            }
        }

        $this->keepLockedExtra();

        $this->validate();

        $type = $this->letterType();
        assert($type instanceof LetterType);

        if (! $this->letter->exists) {
            $this->authorize('create', $this->newLetter($this->type));
        }

        return $this->transaction(fn (): Letter => SaveLetter::make()->execute(
            letter: $this->letter,
            type: $type,
            source: $this->source,
            user: $this->printer(),
            details: $this->details($type),
            extra: $this->payload($type->extraFields(), $this->extra),
        ));
    }
}
