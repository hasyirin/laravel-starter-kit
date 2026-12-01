<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

enum SsoConfirmationMethod: string implements IsConfirmationMethod
{
    case Sso = 'sso';

    public static function registerRoute(): void
    {
        Route::middleware(['web', 'auth'])->get('sso-confirm-test', function (): RedirectResponse {
            IdentityConfirmation::record(self::Sso);

            return redirect()->intended('/');
        })->name('sso.confirm');

        Route::getRoutes()->refreshNameLookups();
    }

    public static function returnTo(string $path): void
    {
        Livewire::withHeaders(['X-Livewire' => 'true']);
        Livewire::withQueryParams(['components' => [['snapshot' => json_encode(['memo' => ['path' => $path]])]]]);
    }

    public function available(User $person): bool
    {
        return true;
    }

    public function view(): string
    {
        return 'tests::confirmation-methods.sso';
    }

    public function redirectUrl(): string
    {
        return route('sso.confirm');
    }
}
