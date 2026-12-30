<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Policies;

use App\Domain\Shared\Letter\Enums\FieldType;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Model;

class LetterPolicy
{
    public function view(User $user, Letter $letter): bool
    {
        return $this->allowedBySource($user, $letter, 'view');
    }

    public function print(User $user, Letter $letter): bool
    {
        return $this->allowedBySource($user, $letter, 'print');
    }

    public function create(User $user, Letter $letter): bool
    {
        $source = $letter->source;

        if ($source === null) {
            return false;
        }

        $key = $letter->getAttributes()['type'] ?? null;

        if (is_string($key)) {
            $type = LetterTypes::tryFind($key);

            return $type instanceof LetterType && $this->creates($user, $type, $source);
        }

        return collect(LetterTypes::forSource($source))->contains(fn (LetterType $type): bool => $this->creates($user, $type, $source));
    }

    public function update(User $user, Letter $letter): bool
    {
        return $this->allowedBySource($user, $letter, 'update');
    }

    public function delete(User $user, Letter $letter): bool
    {
        if (LetterTypes::tryFind($letter->type)?->deletable() === false) {
            return false;
        }

        return $this->allowedBySource($user, $letter, 'delete');
    }

    private function creates(User $user, LetterType $type, Model $source): bool
    {
        if (! $source instanceof ($type->source())) {
            return false;
        }

        $signerRequired = $type->signer() === SignerRequirement::Required;

        if (! $type->allowedFor($user) || ! $type->creatableByHand() || ($signerRequired && $user->cannot($type->sourceAbility('print'), $source))) {
            return false;
        }

        return $user->can($type->sourceAbility('create'), $source) && ! $this->leavesLockedFieldEmpty($user, $type, $source);
    }

    private function leavesLockedFieldEmpty(User $user, LetterType $type, Model $source): bool
    {
        $locked = $type->lockedFields();
        $extraLocked = in_array('extra', $locked, true);

        $lockedRequired = collect($type->extraFields())->filter(
            fn (Field $field): bool => ($extraLocked || in_array($field->name, $locked, true)) && ! $field->isOptional && $field->type !== FieldType::Group,
        );

        if ($lockedRequired->isEmpty()) {
            return false;
        }

        $defaults = $type->extraDefaults($source, $user);

        return $lockedRequired->contains(fn (Field $field): bool => $field->type === FieldType::Image || blank($defaults[$field->name] ?? null));
    }

    private function allowedBySource(User $user, Letter $letter, string $ability): bool
    {
        $source = $letter->source;

        if ($source === null) {
            return false;
        }

        $type = LetterTypes::tryFind($letter->type);

        if (! $type instanceof LetterType) {
            return match ($ability) {
                'view' => $user->can('view', $source) && $user->can('update', $source),
                'delete' => $user->can('update', $source),
                default => false,
            };
        }

        if (! in_array($ability, ['view', 'delete'], true) && ! $type->allowedFor($user)) {
            return false;
        }

        return $user->can($type->sourceAbility($ability), $source);
    }
}
