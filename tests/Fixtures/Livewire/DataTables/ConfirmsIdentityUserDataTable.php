<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\DataTables;

use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Livewire\DataTables\Concerns\ConfirmsIdentityInActions;
use App\Livewire\DataTables\DataTable;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

class ConfirmsIdentityUserDataTable extends DataTable
{
    use ConfirmsIdentityInActions;

    public int $runs = 0;

    /**
     * @return Builder<User>
     */
    protected function query(): Builder
    {
        return User::query();
    }

    /**
     * @return array<int, TextColumn>
     */
    protected function columns(): array
    {
        return [TextColumn::make('name')];
    }

    /**
     * @return array<int, Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('touch')->requiresConfirmation()->action(function (Action $action): void {
                $this->haltUnlessIdentityConfirmed($action, [ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso]);

                $this->runs++;
            }),
        ];
    }
}
