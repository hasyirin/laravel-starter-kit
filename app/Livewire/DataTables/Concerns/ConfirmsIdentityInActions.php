<?php

declare(strict_types=1);

namespace App\Livewire\DataTables\Concerns;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Livewire\Concerns\ConfirmsIdentity;
use Filament\Actions\Action;
use Illuminate\Support\Arr;

trait ConfirmsIdentityInActions
{
    use ConfirmsIdentity;

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     */
    protected function haltUnlessIdentityConfirmed(Action $action, IsConfirmationMethod|array|null $by = null): void
    {
        if ($this->identityConfirmed('callMountedAction', $by)) {
            return;
        }

        $action->halt();
    }

    /**
     * @return array<mixed>|null
     */
    protected function confirmationState(string $action): ?array
    {
        if ($action !== 'callMountedAction') {
            return [];
        }

        return [
            'mountedActions' => collect($this->mountedActions ?? [])
                ->map(fn (array $mounted): array => Arr::only($mounted, ['name', 'arguments', 'context']))
                ->all(),
        ];
    }

    /**
     * @param  array<mixed>  $state
     */
    protected function restoreConfirmationState(string $action, array $state): void
    {
        $mountedActions = $state['mountedActions'] ?? null;

        if ($action !== 'callMountedAction' || ! is_array($mountedActions)) {
            return;
        }

        foreach (collect($mountedActions)->values() as $index => $mounted) {
            if (! $this->mountActionAgain($mounted, $index)) {
                // A nested action that cannot mount again must not let its parent action run instead.
                $this->mountedActions = [];

                return;
            }
        }
    }

    private function mountActionAgain(mixed $mounted, int $index): bool
    {
        if (! is_array($mounted) || ! is_string($mounted['name'] ?? null)) {
            return false;
        }

        /** @var array<string, mixed> $arguments */
        $arguments = is_array($mounted['arguments'] ?? null) ? $mounted['arguments'] : [];

        /** @var array<string, mixed> $context */
        $context = is_array($mounted['context'] ?? null) ? $mounted['context'] : [];

        $this->mountAction($mounted['name'], $arguments, $context);

        return count($this->mountedActions ?? []) === $index + 1;
    }
}
