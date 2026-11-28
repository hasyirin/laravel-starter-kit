<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Support\IdentityConfirmation;
use App\Http\Enums\Area;

trait ConfirmsIdentity
{
    protected function identityConfirmed(?IsConfirmationMethod $by = null): bool
    {
        if (IdentityConfirmation::confirmed($by)) {
            return true;
        }

        session()->put('url.intended', $this->confirmationReturnUrl());

        $this->redirectRoute('password.confirm', $this->confirmationParameters($by));

        return false;
    }

    protected function confirmationReturnUrl(): string
    {
        return route(Area::current()->route('settings'), ['tab' => 'security']);
    }

    protected function ensureIdentityConfirmed(?IsConfirmationMethod $by = null): void
    {
        if ($this->identityConfirmed($by)) {
            return;
        }

        // Livewire runs no redirect of a component that mounts inside an update, so throw the redirect.
        abort(to_route('password.confirm', $this->confirmationParameters($by)));
    }

    /**
     * @return array{method?: string|int}
     */
    private function confirmationParameters(?IsConfirmationMethod $by): array
    {
        if (! $by instanceof IsConfirmationMethod) {
            return [];
        }

        return ['method' => $by->value];
    }
}
