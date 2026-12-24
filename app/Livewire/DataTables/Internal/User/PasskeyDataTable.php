<?php

declare(strict_types=1);

namespace App\Livewire\DataTables\Internal\User;

use App\Domain\User\Actions\Management\RevokeUserPasskey;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Livewire\DataTables\PasskeyDataTable as DataTable;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Passkeys\Passkey;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Locked;

#[Defer]
class PasskeyDataTable extends DataTable
{
    #[Locked]
    public User $user;

    public function mount(): void
    {
        $this->authorize('view', $this->user);
    }

    /**
     * @return HasMany<Passkey, Model>
     */
    protected function relationship(): HasMany
    {
        return $this->user->passkeys()->latest();
    }

    /**
     * @return array<int, Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('revoke')
                ->label((string) __('user/users.passkeys_tab.revoke'))
                ->icon(Heroicon::Trash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading((string) __('user/users.passkeys_tab.revoke_heading'))
                ->modalSubmitActionLabel((string) __('user/users.passkeys_tab.revoke'))
                ->visible(fn (): bool => $this->revocable())
                ->action(function (Passkey $passkey): void {
                    $this->authorize('update', $this->user);

                    RevokeUserPasskey::make()->execute($this->actor(), $this->user, $passkey->id);

                    Flux::toast(variant: 'success', text: __('user/users.passkeys_tab.revoked'));
                }),
        ];
    }

    private function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }

    private function revocable(): bool
    {
        return $this->can('update', $this->user) && ! Impersonation::targetsSelf($this->actor(), $this->user);
    }
}
