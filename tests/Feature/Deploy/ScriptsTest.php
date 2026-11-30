<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

test('the deploy scripts take the composer flags from APP_ENV only', function (string $script): void {
    expect(File::get(base_path($script)))->not->toContain('--no-dev');
})->with(['deploy/install.sh', 'deploy/update.sh']);

test('the deploy scripts read APP_ENV before they change anything', function (string $script, string $firstChange): void {
    $contents = File::get(base_path($script));

    $resolve = strpos($contents, 'resolve_app_env');
    $change = strpos($contents, $firstChange);

    expect($resolve)->toBeInt()
        ->and($change)->toBeInt()
        ->and($resolve)->toBeLessThan($change);
})->with([
    'install' => ['deploy/install.sh', 'trap finish EXIT'],
    'update' => ['deploy/update.sh', 'php artisan down --render'],
]);

test('the deploy scripts warn when debug is on', function (string $script): void {
    expect(File::get(base_path($script)))->toContain('warn_debug');
})->with(['deploy/install.sh', 'deploy/update.sh']);
