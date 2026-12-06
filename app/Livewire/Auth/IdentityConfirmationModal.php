<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Domain\User\Support\ConfirmationMethods;
use App\Livewire\Modal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class IdentityConfirmationModal extends Modal
{
    #[Locked]
    public ?string $host = null;

    /** @var list<string>|null */
    #[Locked]
    public ?array $methods = null;

    #[On('show')]
    public function show(?string $host = null, mixed $methods = null): void
    {
        if ($methods !== null && ! ConfirmationMethods::isValueList($methods)) {
            return;
        }

        $this->host = $host;
        $this->methods = $methods;

        parent::show();
    }

    protected function getListeners(): array
    {
        return [...parent::getListeners(), IdentityConfirmationForm::event() => 'close'];
    }

    public function render(): View
    {
        return view('livewire.auth.identity-confirmation-modal');
    }
}
