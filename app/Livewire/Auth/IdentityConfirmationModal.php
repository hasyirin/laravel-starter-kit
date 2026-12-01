<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Livewire\Modal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class IdentityConfirmationModal extends Modal
{
    #[Locked]
    public ?string $host = null;

    #[Locked]
    public ?string $method = null;

    #[On('show')]
    public function show(?string $host = null, ?string $method = null): void
    {
        $this->host = $host;
        $this->method = $method;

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
