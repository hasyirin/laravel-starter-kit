<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Concerns;

use App\Domain\Shared\Letter\Support\Field;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

trait ValidatesLetterFields
{
    /**
     * @param  list<Field>  $fields
     * @param  array<array-key, mixed>  $values
     * @param  list<Model>  $mediaOwners
     * @return array<array-key, mixed>
     */
    protected function validatedFields(array $fields, #[SensitiveParameter] array $values, array $mediaOwners): array
    {
        $validated = validator($values, Field::rules($fields, $mediaOwners), attributes: Field::attributes($fields))->validate();

        return $this->inInputOrder($validated, $values);
    }

    /**
     * The validator can put a later table row before an earlier one, so each level takes the key order of the input again.
     *
     * @param  array<array-key, mixed>  $validated
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    private function inInputOrder(#[SensitiveParameter] array $validated, #[SensitiveParameter] array $input): array
    {
        $ordered = collect($input)
            ->filter(fn (#[SensitiveParameter] mixed $value, int|string $key): bool => array_key_exists($key, $validated))
            ->map(function (#[SensitiveParameter] mixed $value, int|string $key) use ($validated): mixed {
                $kept = $validated[$key];

                if (! is_array($kept) || ! is_array($value)) {
                    return $kept;
                }

                return $this->inInputOrder($kept, $value);
            })
            ->all();

        return $ordered + $validated;
    }
}
