<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\IdentityConfirmation;
use App\Http\Responses\LoginResponse;
use App\Livewire\Component;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class IdentityConfirmationForm extends Component
{
    #[Locked]
    public ?string $host = null;

    #[Locked]
    public ?string $method = null;

    public string $password = '';

    public static function event(): string
    {
        return self::class.':confirmed';
    }

    public static function redirectEvent(): string
    {
        return self::class.':redirecting';
    }

    public function confirmPassword(): void
    {
        $password = (string) $this->pull('password');

        if (! IdentityConfirmation::byPassword($password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        $this->finish();
    }

    public function confirmPasskey(): void
    {
        if (! IdentityConfirmation::confirmed(ConfirmationMethod::Passkey)) {
            return;
        }

        $this->finish();
    }

    public function confirmElsewhere(string $method): void
    {
        $confirmationMethod = $this->methods()->get($method);
        $url = $confirmationMethod?->redirectUrl();

        if (! $confirmationMethod instanceof IsConfirmationMethod || $url === null) {
            return;
        }

        if ($this->host !== null) {
            $this->dispatch(self::redirectEvent(), host: $this->host, method: (string) $confirmationMethod->value);

            return;
        }

        $this->redirect($url);
    }

    /**
     * @return Collection<string, IsConfirmationMethod>
     */
    private function methods(): Collection
    {
        $only = $this->method === null ? null : ConfirmationMethods::tryFind($this->method);

        return ConfirmationMethods::available($only);
    }

    private function finish(): void
    {
        if ($this->host !== null) {
            $this->dispatch(self::event(), host: $this->host);

            return;
        }

        /** @var User $user */
        $user = auth()->user();

        $this->redirectIntended(default: LoginResponse::home($user));
    }

    public function render(): View
    {
        return view('livewire.auth.identity-confirmation-form', ['methods' => $this->methods()]);
    }
}
