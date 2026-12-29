<?php

declare(strict_types=1);

namespace App\Domain\Shared\Media\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Validation\Validator;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class Uploads implements ValidationRule, ValidatorAwareRule
{
    private ?Validator $validator = null;

    /**
     * @param  list<string|ValidationRule>|string  $rules
     */
    public function __construct(private readonly array|string $rules) {}

    /**
     * @param  list<string|ValidationRule>|string  $rules
     */
    public static function rejection(TemporaryUploadedFile $file, array|string $rules, ?string $attribute = null): ?string
    {
        $validator = validator(['file' => $file], ['file' => $rules], [], ['file' => $attribute]);

        return $validator->fails()
            ? (string) __('common/uploads.rejected', ['name' => $file->getClientOriginalName(), 'reason' => $validator->errors()->first('file')])
            : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $invalid = false;

        foreach (is_array($value) ? $value : [] as $item) {
            if (! is_array($item) || ! is_string($item['uuid'] ?? null) || $item['uuid'] === '') {
                if (! $invalid) {
                    $fail((string) __('common/uploads.invalid'));
                    $invalid = true;
                }

                continue;
            }

            if (! isset($item['upload'])) {
                continue;
            }

            $file = is_string($item['upload']) ? TemporaryUploadedFile::unserializeFromLivewireRequest($item['upload']) : null;

            if (! $file instanceof TemporaryUploadedFile || ! $file->exists()) {
                $fail((string) __('common/uploads.expired', ['name' => is_string($item['name'] ?? null) ? $item['name'] : '']));

                continue;
            }

            if (($rejection = self::rejection($file, $this->rules, $this->attributeName($attribute))) !== null) {
                $fail($rejection);
            }
        }
    }

    public function setValidator(Validator $validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    private function attributeName(string $attribute): ?string
    {
        if (! $this->validator instanceof Validator) {
            return null;
        }

        $name = $this->validator->getDisplayableAttribute($attribute);
        $unnamed = str($attribute)->snake()->replace('_', ' ')->value();

        if (in_array($name, [$attribute, $unnamed], true)) {
            return $this->validator->getDisplayableAttribute(str($attribute)->afterLast('.')->value());
        }

        return $name;
    }
}
