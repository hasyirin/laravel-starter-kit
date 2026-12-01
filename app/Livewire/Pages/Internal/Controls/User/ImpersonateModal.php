<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Internal\Controls\User;

use App\Domain\Shared\Organization\Models\Branch;
use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\User\Actions\Impersonation\StartImpersonation;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Http\Responses\LoginResponse;
use App\Livewire\Concerns\ConfirmsIdentity;
use App\Livewire\Modal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class ImpersonateModal extends Modal
{
    use ConfirmsIdentity;

    #[Locked]
    public Role|Organization|Department|Branch|null $parent = null;

    #[Locked]
    public bool $startsOnIndexPage = false;

    #[Locked]
    public ?User $user = null;

    #[On('show')]
    public function show(?int $id = null): void
    {
        $this->user = User::query()->findOrFail($id);

        $this->authorizeImpersonation();

        parent::show();
    }

    public function impersonate(): void
    {
        $user = $this->authorizeImpersonation();

        if (! $this->identityConfirmed(__FUNCTION__)) {
            return;
        }

        /** @var User $impersonator */
        $impersonator = auth()->user();

        $startUrl = $this->startUrl($user);
        $landingUrl = $this->opensStartPage($user) ? $startUrl : LoginResponse::home($user);

        StartImpersonation::make()->execute($impersonator, $user, $startUrl);

        $this->redirect($landingUrl);
    }

    /**
     * @return array<mixed>
     */
    protected function confirmationState(string $action): array
    {
        return ['user' => $this->user?->id];
    }

    /**
     * @param  array<mixed>  $state
     */
    protected function restoreConfirmationState(string $action, array $state): void
    {
        $id = $state['user'] ?? null;

        abort_unless(is_int($id), 404);

        $this->show($id);
    }

    private function authorizeImpersonation(): User
    {
        /** @var User $impersonator */
        $impersonator = auth()->user();

        abort_unless($this->user instanceof User && Impersonation::allows($impersonator, $this->user), 403);

        return $this->user;
    }

    private function startUrl(User $user): string
    {
        if ($this->startsOnIndexPage) {
            return route('internal.controls.users.index');
        }

        return Show::url($user, $this->parent);
    }

    private function opensStartPage(User $user): bool
    {
        if (! $user->can(config()->string('system.permissions.internal.access'))) {
            return false;
        }

        if ($this->startsOnIndexPage) {
            return $user->can('viewAny', User::class);
        }

        if ($this->parent !== null && $user->cannot('view', $this->parent)) {
            return false;
        }

        return $user->can('view', $user);
    }

    public function render(): View
    {
        return view('livewire.pages.internal.controls.user.impersonate-modal');
    }
}
