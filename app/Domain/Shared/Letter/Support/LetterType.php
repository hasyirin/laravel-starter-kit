<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Support;

use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Models\Letterhead;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Hasyirin\RunningNumber\Enums\ResetInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use IntlDateFormatter;
use LogicException;

abstract class LetterType
{
    abstract public function view(): string;

    /**
     * @return list<Field>
     */
    abstract public function fields(): array;

    /**
     * @return class-string<Model>
     */
    abstract public function source(): string;

    /**
     * @return array<string, mixed>
     */
    abstract public function data(Model $source, CarbonImmutable $date): array;

    public function label(): string
    {
        return str(LetterTypes::keyOf($this))->headline()->value();
    }

    public function locale(): string
    {
        return config()->string('system.locale');
    }

    public function dateFormat(): string
    {
        return 'd MMMM y';
    }

    public function signer(): SignerRequirement
    {
        return SignerRequirement::Optional;
    }

    /**
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    public function signers(Builder $users, User $printer, ?Model $source = null): Builder
    {
        return $users;
    }

    /**
     * @return Builder<User>
     */
    public static function signerQuery(User $printer, bool $acrossOrganizations)
    {
        $organizationId = $printer->profile?->organization_id;

        $users = User::query()
            ->whereHas('profile', fn (Builder $profile): Builder => $profile
                ->whereNotNull('position_id')
                ->unless($acrossOrganizations, fn (Builder $own): Builder => $own->where('organization_id', $organizationId)))
            ->orderBy('name');

        if (! $acrossOrganizations && $organizationId === null) {
            return $users->whereKey([]);
        }

        return $users;
    }

    public function allowedFor(User $printer): bool
    {
        return true;
    }

    /**
     * @return bool
     */
    public function creatableByHand()
    {
        return true;
    }

    /**
     * @return bool
     */
    public function deletable()
    {
        return true;
    }

    public function keepsPrints(): bool
    {
        return false;
    }

    public function letterhead(): Letterhead|LetterheadView|null
    {
        return null;
    }

    /**
     * @return bool
     */
    public function offersCarbonCopies()
    {
        return true;
    }

    public function offersLetterhead(): bool
    {
        return true;
    }

    public function offersComputerSigned(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public function lockedFields(): array
    {
        return [];
    }

    /**
     * @return list<Field>
     */
    public function extraFields(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function extraDefaults(Model $source, User $user)
    {
        return [];
    }

    public function numbering(): NumberingMode
    {
        return NumberingMode::Manual;
    }

    /**
     * @return list<string|int>
     */
    public function sequenceKey(Letter $letter, User $printer): array
    {
        $signature = $letter->signature;

        $organizationId = $signature === null
            ? $printer->profile?->organization_id
            : $signature->profile()->withTrashed()->first()?->organization_id;

        throw_if($organizationId === null, ValidationException::withMessages(['reference_number' => __('letters/letters.organization_required')]));

        return [LetterTypes::keyOf($this), $organizationId];
    }

    public function sequenceReset(): ResetInterval
    {
        return ResetInterval::NEVER;
    }

    public function reference(int $number, Letter $letter): string
    {
        return (string) $number;
    }

    /**
     * @return void
     */
    public function numbered(Letter $letter, Model $source, User $printer) {}

    public function sourceAbility(string $letterAbility): string
    {
        return match ($letterAbility) {
            'create', 'update', 'delete' => 'update',
            default => 'view',
        };
    }

    final public function letterDate(CarbonImmutable $date): string
    {
        return (string) new IntlDateFormatter(
            $this->locale(),
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            new DateTimeZone($date->format('P')),
            IntlDateFormatter::GREGORIAN,
            $this->dateFormat(),
        )->format($date);
    }

    final public function letterData(Model $source, CarbonImmutable $date): LetterData
    {
        $values = $this->data($source, $date);
        $key = LetterTypes::keyOf($this);
        $fields = $this->fields();
        $declared = collect($fields)->map(fn (Field $field): string => $field->name);

        $undeclared = collect($values)->keys()->diff($declared)->first();
        throw_if($undeclared !== null, LogicException::class, "{$key}: undeclared letter data [{$undeclared}]");

        $required = collect($fields)
            ->reject(fn (Field $field): bool => $field->isOptional)
            ->map(fn (Field $field): string => $field->name);
        $missing = $required->diff(collect($values)->keys())->first();
        throw_if($missing !== null, LogicException::class, "{$key}: missing letter data [{$missing}]");

        validator($values, Field::rules($fields, [$source]), attributes: Field::attributes($fields))->validate();

        return LetterData::from($fields, $values, [$source]);
    }
}
