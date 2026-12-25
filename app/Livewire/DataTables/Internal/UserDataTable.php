<?php

declare(strict_types=1);

namespace App\Livewire\DataTables\Internal;

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Actions\Management\DeleteOtherUser;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Filament\Actions\CreateAction;
use App\Filament\Actions\DeleteAction;
use App\Filament\Actions\ViewAction;
use App\Filament\Tables\Columns\TimestampColumn;
use App\Livewire\DataTables\DataTable;
use App\Livewire\Pages\Internal\Controls\User\ImpersonateModal;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Defer;

#[Defer]
class UserDataTable extends DataTable
{
    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    /**
     * @return Builder<User>
     */
    protected function query(): Builder
    {
        return User::query()->with('profile.roles');
    }

    /**
     * @return array<int, Action>
     */
    protected function headerActions(): array
    {
        return [
            CreateAction::make()
                ->label((string) __('user/users.user'))
                ->visible(fn (): bool => Feature::UserCreation->enabled() && $this->can('create', User::class))
                ->action($this->to(...)),
        ];
    }

    /**
     * @return array<int, Column>
     */
    protected function columns(): array
    {
        return [
            TextColumn::make('name')->label((string) __('common/inputs.name'))->searchable()->sortable(),
            TextColumn::make('email')->label((string) __('common/inputs.email'))->searchable()->sortable(),
            TextColumn::make('phone')->label((string) __('common/inputs.phone'))->searchable(),
            TextColumn::make('roles')
                ->label((string) __('user/users.roles'))
                ->badge()
                ->getStateUsing(fn (User $user): array => $user->profile?->roles->pluck('label')->all() ?? []),
            TextColumn::make('status')->label((string) __('user/users.status'))->badge(),
            TimestampColumn::make('created_at'),
        ];
    }

    /**
     * @return array<int, BaseFilter>
     */
    protected function filters(): array
    {
        return [
            SelectFilter::make('status')
                ->label((string) __('user/users.status'))
                ->options(UserStatus::class)
                ->query(fn (Builder $query, array $data): Builder => $this->withStatus($query, $data['value'] ?? null)),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function actions(): array
    {
        return [
            ViewAction::make()
                ->visible(fn (User $user): bool => $this->can('view', $user))
                ->action($this->to(...)),

            Action::make('impersonate')
                ->label((string) __('user/users.impersonation.action'))
                ->icon(Heroicon::UserCircle)
                ->visible(fn (User $user): bool => $this->impersonatable($user))
                ->action(fn (User $user) => $this->dispatch('show', id: $user->id)->to(ImpersonateModal::class)),

            DeleteAction::make()
                ->through(DeleteOtherUser::class)
                ->visible(fn (User $user): bool => $this->deletable($user)),
        ];
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function withStatus(Builder $query, mixed $value): Builder
    {
        if (blank($value)) {
            return $query;
        }

        $status = is_string($value) ? UserStatus::tryFrom($value) : null;

        return match ($status) {
            UserStatus::Active => $query->whereNull('deactivated_at'),
            UserStatus::Deactivated => $query->whereNotNull('deactivated_at'),
            null => $query->whereKey([]),
        };
    }

    private function deletable(User $user): bool
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $this->can('delete', $user) && ! Impersonation::targetsSelf($actor, $user);
    }

    private function impersonatable(User $user): bool
    {
        /** @var User $actor */
        $actor = auth()->user();

        return Impersonation::allows($actor, $user);
    }

    protected function to(?User $record = null): void
    {
        if (! $record instanceof User) {
            $this->redirect(route('internal.controls.users.create'), navigate: true);

            return;
        }

        $this->redirect(route('internal.controls.users.show', $record), navigate: true);
    }
}
