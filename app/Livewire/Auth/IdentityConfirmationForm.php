<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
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

    /** @var list<string>|null */
    #[Locked]
    public ?array $methods = null;

    public string $password = '';

    public string $code = '';

    public static function event(): string
    {
        return self::class.':confirmed';
    }

    public static function redirectEvent(): string
    {
        return self::class.':redirecting';
    }

    public function mount(?string $method = null): void
    {
        if ($method === null) {
            return;
        }

        $this->methods = explode(',', $method);
    }

    public function confirmPassword(): void
    {
        $password = (string) $this->pull('password');

        if (! IdentityConfirmation::byPassword($password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        $this->finish();
    }

    public function confirmCode(): void
    {
        $code = (string) $this->pull('code');

        if (! IdentityConfirmation::byTwoFactorCode($code)) {
            throw ValidationException::withMessages(['code' => __('auth/confirm-identity.two_factor.wrong')]);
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
        $confirmationMethod = $this->availableMethods()->get($method);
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
     * @return list<IsConfirmationMethod>
     */
    private function neededMethods(): array
    {
        return ConfirmationMethods::tryFindMany($this->methods ?? []);
    }

    /**
     * @return Collection<string, IsConfirmationMethod>
     */
    private function availableMethods(): Collection
    {
        $needed = $this->neededMethods();

        if ($needed === []) {
            return ConfirmationMethods::available();
        }

        return ConfirmationMethods::available($needed);
    }

    /**
     * @param  Collection<string, IsConfirmationMethod>  $available
     */
    private function showingTwoFactorHint(Collection $available): bool
    {
        if ($available->isNotEmpty() || ! Feature::TwoFactorAuthentication->enabled()) {
            return false;
        }

        // The Security tab belongs to the impersonated user, so it cannot help the impersonator.
        if (Impersonation::active()) {
            return false;
        }

        return in_array(ConfirmationMethod::TwoFactor, $this->neededMethods(), true);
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
        $available = $this->availableMethods();

        return view('livewire.auth.identity-confirmation-form', [
            'available' => $available,
            'switchable' => $available->containsStrict(ConfirmationMethod::Password) && $available->containsStrict(ConfirmationMethod::TwoFactor),
            'showingTwoFactorHint' => $this->showingTwoFactorHint($available),
        ]);
    }
}
