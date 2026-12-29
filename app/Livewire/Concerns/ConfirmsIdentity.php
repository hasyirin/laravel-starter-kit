<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\IdentityConfirmation;
use App\Http\Enums\Area;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use Illuminate\Support\Arr;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Livewire;
use Livewire\Mechanisms\DataStore;

trait ConfirmsIdentity
{
    private const string ACTION_AWAITING_REDIRECT_KEY = 'identity_confirmation.action_awaiting_redirect';

    private const int ACTION_AWAITING_REDIRECT_SECONDS = 600;

    #[Locked]
    public ?string $actionAwaitingConfirmation = null;

    /** @var list<string>|null */
    #[Locked]
    public ?array $methodsAwaitingConfirmation = null;

    /** @var array<mixed>|null */
    #[Locked]
    public ?array $stateAwaitingConfirmation = null;

    public function bootConfirmsIdentity(): void
    {
        // An attribute cannot call IdentityConfirmationForm::event(), so register the listeners as #[On] does.
        resolve(DataStore::class)->push($this, 'listenersFromAttributes', 'resumeConfirmedAction', IdentityConfirmationForm::event());
        resolve(DataStore::class)->push($this, 'listenersFromAttributes', 'redirectForConfirmation', IdentityConfirmationForm::redirectEvent());
    }

    public function mountConfirmsIdentity(): void
    {
        $waiting = $this->actionAwaitingRedirect();

        if (data_get(session(self::ACTION_AWAITING_REDIRECT_KEY), 'component') === static::class) {
            session()->forget(self::ACTION_AWAITING_REDIRECT_KEY);
        }

        if ($waiting === null) {
            return;
        }

        ['action' => $action, 'methods' => $methods, 'state' => $state] = $waiting;

        $this->actionAwaitingConfirmation = $action;
        $this->methodsAwaitingConfirmation = $methods;
        $this->stateAwaitingConfirmation = $state;

        // Run the action in a Livewire request after the page loads, not in the GET request of the return.
        $this->js('$wire.resumeConfirmedAction('.Js::from($this->getId()).')');
    }

    public function resumeConfirmedAction(?string $host = null): void
    {
        $action = $this->actionAwaitingConfirmation;

        if ($host !== $this->getId() || $action === null) {
            $this->skipRender();

            return;
        }

        $state = $this->stateAwaitingConfirmation;

        $this->actionAwaitingConfirmation = null;
        $this->methodsAwaitingConfirmation = null;
        $this->stateAwaitingConfirmation = null;

        if ($state !== null) {
            $this->restoreConfirmationState($action, $state);
        }

        $this->{$action}();
    }

    public function redirectForConfirmation(?string $host = null, ?string $method = null): void
    {
        $action = $this->actionAwaitingConfirmation;

        if ($host !== $this->getId() || $action === null) {
            $this->skipRender();

            return;
        }

        $confirmationMethod = ConfirmationMethods::available()->get((string) $method);
        $url = $confirmationMethod?->redirectUrl();

        if (! $confirmationMethod instanceof IsConfirmationMethod || $url === null) {
            return;
        }

        if ($this->methodsAwaitingConfirmation !== null && ! in_array((string) $confirmationMethod->value, $this->methodsAwaitingConfirmation, true)) {
            return;
        }

        $this->keepActionAwaitingRedirect($action);

        session()->put('url.intended', $this->confirmationPageUrl());

        $this->redirect($url);
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     */
    protected function identityConfirmed(string $action, IsConfirmationMethod|array|null $by = null): bool
    {
        session()->forget(self::ACTION_AWAITING_REDIRECT_KEY);

        if (IdentityConfirmation::confirmed($by)) {
            return true;
        }

        $methods = $this->confirmationMethodValues($by);

        $this->actionAwaitingConfirmation = $action;
        $this->methodsAwaitingConfirmation = $methods;
        $this->stateAwaitingConfirmation = null;

        $this->dispatch('show', host: $this->getId(), methods: $methods)->to(IdentityConfirmationModal::class);

        return false;
    }

    /**
     * @return array<mixed>|null
     */
    protected function confirmationState(string $action): ?array
    {
        return [];
    }

    /**
     * @param  array<mixed>  $state
     */
    protected function restoreConfirmationState(string $action, array $state): void {}

    protected function confirmationReturnUrl(): string
    {
        return route(Area::current()->route('settings'), ['tab' => 'security']);
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     */
    protected function ensureIdentityConfirmed(IsConfirmationMethod|array|null $by = null): void
    {
        if (IdentityConfirmation::confirmed($by)) {
            return;
        }

        session()->forget(self::ACTION_AWAITING_REDIRECT_KEY);
        session()->put('url.intended', $this->confirmationReturnUrl());

        // Livewire runs no redirect of a component that mounts inside an update, so throw the redirect.
        abort(to_route('password.confirm', $this->confirmationParameters($by)));
    }

    private function keepActionAwaitingRedirect(string $action): void
    {
        $state = $this->confirmationState($action);

        if ($state === null) {
            session()->forget(self::ACTION_AWAITING_REDIRECT_KEY);

            return;
        }

        session()->put(self::ACTION_AWAITING_REDIRECT_KEY, [
            'user' => auth()->id(),
            'component' => static::class,
            'page' => Livewire::originalPath(),
            'action' => $action,
            'methods' => $this->methodsAwaitingConfirmation,
            'state' => $state,
            'at' => now()->unix(),
        ]);
    }

    /**
     * @return array{action: string, methods: list<string>|null, state: array<mixed>}|null
     */
    protected function actionAwaitingRedirect(): ?array
    {
        $waiting = session(self::ACTION_AWAITING_REDIRECT_KEY);

        if (! is_array($waiting) || ($waiting['component'] ?? null) !== static::class) {
            return null;
        }

        if (! array_key_exists('user', $waiting) || $waiting['user'] !== auth()->id()) {
            return null;
        }

        if (($waiting['page'] ?? null) !== Livewire::originalPath()) {
            return null;
        }

        $action = $waiting['action'] ?? null;
        $methods = $waiting['methods'] ?? null;
        $state = $waiting['state'] ?? null;

        if (! is_string($action) || ! is_array($state) || ($methods !== null && ! ConfirmationMethods::isValueList($methods))) {
            return null;
        }

        if (! $this->confirmedAfterRedirect($waiting['at'] ?? null, $methods)) {
            return null;
        }

        return ['action' => $action, 'methods' => $methods, 'state' => $state];
    }

    /**
     * @param  list<string>|null  $methods
     */
    private function confirmedAfterRedirect(mixed $at, ?array $methods): bool
    {
        if (! is_int($at) || now()->unix() - $at > self::ACTION_AWAITING_REDIRECT_SECONDS) {
            return false;
        }

        if ($methods === null) {
            return IdentityConfirmation::confirmedSince($at);
        }

        $confirmationMethods = ConfirmationMethods::tryFindMany($methods);

        if ($confirmationMethods === []) {
            return false;
        }

        return IdentityConfirmation::confirmedSince($at, $confirmationMethods);
    }

    private function confirmationPageUrl(): string
    {
        $query = (string) parse_url((string) request()->header('Referer'), PHP_URL_QUERY);

        if ($query === '') {
            return Livewire::originalUrl();
        }

        return Livewire::originalUrl().'?'.$query;
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     * @return array{method?: string}
     */
    private function confirmationParameters(IsConfirmationMethod|array|null $by): array
    {
        $methods = $this->confirmationMethodValues($by);

        if ($methods === null) {
            return [];
        }

        return ['method' => collect($methods)->join(',')];
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     * @return list<string>|null
     */
    private function confirmationMethodValues(IsConfirmationMethod|array|null $by): ?array
    {
        if ($by === null) {
            return null;
        }

        $values = collect(Arr::wrap($by))->map(fn (IsConfirmationMethod $method): string => (string) $method->value);

        return array_values($values->all());
    }
}
