<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Models\Permit;

class PermitHolderLetter extends PermitManualLetter
{
    /**
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    public function signers(Builder $users, User $printer, ?Model $source = null): Builder
    {
        if (! $source instanceof Permit) {
            return $users;
        }

        return $users->where('name', '!=', "{$source->name} Holder");
    }
}
