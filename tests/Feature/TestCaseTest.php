<?php

declare(strict_types=1);

use App\Domain\User\Models\User;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Mechanisms\ExtendBlade\ExtendBlade;

/**
 * The test below depends on this one. This page leaves a stale entry in the Livewire render list, and the next test in the same worker must not see it.
 */
test('the security tab aborts its render when the identity is not confirmed', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('settings', ['tab' => 'security']))
        ->assertRedirect(route('password.confirm'));

    expect(ExtendBlade::isRenderingLivewireComponent())->toBeTrue();
});

test('a Blade condition that is false renders nothing after a test that aborted a render', function (): void {
    expect(trim((string) $this->blade('@if(false) hidden @endif')))->toBeEmpty();
});

test('the tests refuse to run when the config is cached', function (): void {
    $cachedConfig = sys_get_temp_dir().'/config-cache-'.Str::random().'.php';
    File::put($cachedConfig, '<?php return '.var_export(config()->all(), true).';');

    Env::getRepository()->set('APP_CONFIG_CACHE', $cachedConfig);

    try {
        expect(fn () => $this->createApplication())->toThrow(LogicException::class, 'php artisan config:clear');
    } finally {
        Env::getRepository()->clear('APP_CONFIG_CACHE');
        File::delete($cachedConfig);
    }
});
