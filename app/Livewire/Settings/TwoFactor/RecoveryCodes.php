<?php

declare(strict_types=1);

namespace App\Livewire\Settings\TwoFactor;

use App\Domain\User\Models\User;
use App\Livewire\Concerns\ConfirmsIdentity;
use App\Livewire\Concerns\RequiresVerification;
use Exception;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

class RecoveryCodes extends Component
{
    use ConfirmsIdentity;
    use RequiresVerification;

    /** @var list<string> */
    #[Locked]
    public array $recoveryCodes = [];

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->load();
    }

    /**
     * Generate new recovery codes for the user.
     */
    public function regenerate(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__)) {
            return;
        }

        resolve(GenerateNewRecoveryCodes::class)(auth()->user());

        $this->load();
    }

    /**
     * Load the recovery codes for the user.
     */
    private function load(): void
    {
        /** @var User $user */
        $user = auth()->user();

        if (! $user->hasEnabledTwoFactorAuthentication() || ! $user->two_factor_recovery_codes) {
            return;
        }

        try {
            $this->recoveryCodes = array_values(collect($user->recoveryCodes())
                ->filter(fn (mixed $code): bool => is_string($code))
                ->all());
        } catch (Exception) {
            $this->addError('recoveryCodes', __('user/settings.recovery_codes.load_failed'));

            $this->recoveryCodes = [];
        }
    }
}
