<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Domain\User\Enums\ConfirmationMethod;
use App\Livewire\Component;
use App\Livewire\Concerns\ConfirmsIdentity;
use Livewire\Attributes\Locked;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

class ConfirmsIdentityHost extends Component
{
    use ConfirmsIdentity;

    #[Locked]
    public bool $continuesAfterRedirect = true;

    public int $plainActionRuns = 0;

    public int $ssoActionRuns = 0;

    public int $passwordActionRuns = 0;

    public int $listActionRuns = 0;

    public string $note = '';

    public function mount(bool $needsSsoOnMount = false, bool $continuesAfterRedirect = true, bool $needsListOnMount = false): void
    {
        $this->continuesAfterRedirect = $continuesAfterRedirect;

        if ($needsListOnMount) {
            $this->ensureIdentityConfirmed([ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso]);
        }

        if (! $needsSsoOnMount) {
            return;
        }

        $this->ensureIdentityConfirmed(SsoConfirmationMethod::Sso);
    }

    public function runPlainAction(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__)) {
            return;
        }

        $this->plainActionRuns++;
    }

    public function runSsoAction(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__, SsoConfirmationMethod::Sso)) {
            return;
        }

        $this->ssoActionRuns++;
    }

    public function runPasswordAction(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__, ConfirmationMethod::Password)) {
            return;
        }

        $this->passwordActionRuns++;
    }

    public function runListAction(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__, [ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso])) {
            return;
        }

        $this->listActionRuns++;
    }

    public function runCodeOrPasskeyAction(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__, [ConfirmationMethod::TwoFactor, ConfirmationMethod::Passkey])) {
            return;
        }

        $this->listActionRuns++;
    }

    /**
     * @return array<mixed>|null
     */
    protected function confirmationState(string $action): ?array
    {
        if (! $this->continuesAfterRedirect) {
            return null;
        }

        return ['note' => $this->note];
    }

    /**
     * @param  array<mixed>  $state
     */
    protected function restoreConfirmationState(string $action, array $state): void
    {
        $this->note = is_string($state['note'] ?? null) ? $state['note'] : '';
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
