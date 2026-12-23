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
    'update' => ['deploy/update.sh', 'begin_update_maintenance'],
]);

test('update.sh sources the maintenance functions before it pulls the code', function (): void {
    $contents = File::get(base_path('deploy/update.sh'));

    $source = strpos($contents, 'source deploy/maintenance.sh');
    $pull = strpos($contents, 'git pull --ff-only');

    expect($source)->toBeInt()
        ->and($pull)->toBeInt()
        ->and($source)->toBeLessThan($pull);
});

test('the deploy scripts warn when debug is on', function (string $script): void {
    expect(File::get(base_path($script)))->toContain('warn_debug');
})->with(['deploy/install.sh', 'deploy/update.sh']);

function updateScriptEndsMaintenanceAfterPull(string $contents): bool
{
    $pull = preg_match('/^\s*git pull --ff-only\s*$/m', $contents, $pullMatch, PREG_OFFSET_CAPTURE);
    $end = preg_match('/^\s*end_update_maintenance\s*$/m', $contents, $endMatch, PREG_OFFSET_CAPTURE);
    $directUp = preg_match('/^\s*(sudo\s.*)?php artisan up\b/m', $contents);

    if ($pull !== 1 || $end !== 1 || $directUp !== 0) {
        return false;
    }

    return $endMatch[0][1] > $pullMatch[0][1];
}

test('update.sh ends maintenance through end_update_maintenance after it pulls the code', function (): void {
    expect(updateScriptEndsMaintenanceAfterPull(File::get(base_path('deploy/update.sh'))))->toBeTrue();
});

test('the end_update_maintenance check fails for an update script that ends maintenance in the wrong way', function (Closure $change): void {
    $original = File::get(base_path('deploy/update.sh'));
    $contents = $change($original);

    expect($contents)->not->toBe($original)
        ->and(updateScriptEndsMaintenanceAfterPull($contents))->toBeFalse();
})->with([
    'no end_update_maintenance call' => [fn (string $contents): string => str_replace("    end_update_maintenance\n", '', $contents)],
    'end_update_maintenance before the pull' => [fn (string $contents): string => str_replace(
        ["    end_update_maintenance\n", "    git pull --ff-only\n"],
        ['', "    end_update_maintenance\n    git pull --ff-only\n"],
        $contents,
    )],
    'php artisan up called directly' => [fn (string $contents): string => str_replace("    end_update_maintenance\n", "    php artisan up\n", $contents)],
    'php artisan up added next to end_update_maintenance' => [fn (string $contents): string => str_replace("    end_update_maintenance\n", "    end_update_maintenance\n    sudo -u www-data php artisan up\n", $contents)],
]);
