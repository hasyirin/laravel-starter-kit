<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Component;
use App\Livewire\Concerns\ConfirmsIdentity;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

class ConfirmsIdentityHost extends Component
{
    use ConfirmsIdentity;

    public bool $plainActionRan = false;

    public bool $ssoActionRan = false;

    public function mount(bool $needsSsoOnMount = false): void
    {
        if (! $needsSsoOnMount) {
            return;
        }

        $this->ensureIdentityConfirmed(SsoConfirmationMethod::Sso);
    }

    public function runPlainAction(): void
    {
        if (! $this->identityConfirmed()) {
            return;
        }

        $this->plainActionRan = true;
    }

    public function runSsoAction(): void
    {
        if (! $this->identityConfirmed(SsoConfirmationMethod::Sso)) {
            return;
        }

        $this->ssoActionRan = true;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
