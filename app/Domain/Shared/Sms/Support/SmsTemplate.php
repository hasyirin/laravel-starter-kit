<?php

declare(strict_types=1);

namespace App\Domain\Shared\Sms\Support;

use LogicException;
use SensitiveParameter;

final readonly class SmsTemplate
{
    /**
     * @param  array<string, string|int>  $values
     */
    public function __construct(public string $key, #[SensitiveParameter] public array $values = [])
    {
        throw_unless(
            str($key)->isMatch('/^[^.]+\.sms\..+$/'),
            LogicException::class,
            "The key {$key} is not an SMS template. Give a key of the shape <file>.sms.<name>.",
        );
    }

    public function render(): string
    {
        $line = __($this->key, $this->values);

        throw_unless(
            trans()->has($this->key) && is_string($line),
            LogicException::class,
            "The SMS template {$this->key} has no line in the language ".app()->getLocale().'.',
        );

        return $line;
    }
}
