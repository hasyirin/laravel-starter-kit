<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Domain\User\Actions\Settings\DeleteUser;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Http\Enums\Area;
use App\Livewire\Actions\Logout;
use App\Livewire\Concerns\ConfirmsIdentity;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DeleteUserForm extends Component
{
    use ConfirmsIdentity;

    public bool $showingDeleteModal = false;

    public function show(): void
    {
        abort_if(Impersonation::active(), 403);

        if (! $this->identityConfirmed()) {
            return;
        }

        $this->showingDeleteModal = true;
    }

    /**
     * Delete the currently authenticated user.
     */
    public function delete(): void
    {
        abort_if(Impersonation::active(), 403);

        if (! $this->identityConfirmed()) {
            return;
        }

        /** @var User $user */
        $user = auth()->user();

        resolve(Logout::class)();
        DeleteUser::make()->execute($user);

        $this->redirect('/', navigate: true);
    }

    protected function confirmationReturnUrl(): string
    {
        return route(Area::current()->route('settings'), ['tab' => 'account']);
    }

    public function render(): View
    {
        return view('livewire.settings.delete-user-form', ['hidden' => Impersonation::active()]);
    }
}
