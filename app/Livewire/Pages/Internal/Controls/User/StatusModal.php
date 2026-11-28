<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Internal\Controls\User;

use App\Domain\User\Actions\Management\ActivateUser;
use App\Domain\User\Actions\Management\DeactivateUser;
use App\Domain\User\Models\User;
use App\Livewire\Concerns\ConfirmsIdentity;
use App\Livewire\Modal;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Livewire;

class StatusModal extends Modal
{
    use ConfirmsIdentity;

    #[Locked]
    public User $user;

    public string $reason = '';

    #[On('show')]
    public function show(): void
    {
        $this->authorizeChange();

        if (! $this->identityConfirmed()) {
            return;
        }

        $this->reset('reason');

        parent::show();
    }

    public function deactivate(): void
    {
        $actor = $this->authorizeChange();

        if (! $this->identityConfirmed()) {
            return;
        }

        $this->validate(['reason' => ['required', 'string', 'max:1000']]);

        DeactivateUser::make()->execute($actor, $this->user, $this->reason);

        $this->finish((string) __('user/users.deactivation.done'));
    }

    public function activate(): void
    {
        $actor = $this->authorizeChange();

        if (! $this->identityConfirmed()) {
            return;
        }

        ActivateUser::make()->execute($actor, $this->user);

        $this->finish((string) __('user/users.activation.done'));
    }

    private function authorizeChange(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        $this->authorize('update', [$this->user, 'status']);

        abort_if($actor->is($this->user), 403);

        return $actor;
    }

    private function finish(string $message): void
    {
        $this->reset('reason');

        $this->close();

        Flux::toast(variant: 'success', text: $message);

        $this->dispatch('refresh')->to(Show::class);
    }

    protected function confirmationReturnUrl(): string
    {
        return Livewire::originalUrl();
    }

    public function render(): View
    {
        return view('livewire.pages.internal.controls.user.status-modal');
    }
}
