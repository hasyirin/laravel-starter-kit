<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ConfirmsIdentity;
use App\Livewire\Concerns\RequiresVerification;
use App\Livewire\Modal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

class PasskeyModal extends Modal
{
    use ConfirmsIdentity;
    use RequiresVerification;

    public static function event(): string
    {
        return static::class.':saved';
    }

    #[On('show')]
    public function show(): void
    {
        if (! $this->identityConfirmed(__FUNCTION__)) {
            return;
        }

        parent::show();
    }

    public function registered(): void
    {
        $this->dispatch(self::event());

        $this->close();
    }

    public function render(): View
    {
        return view('livewire.settings.passkey-modal');
    }
}
