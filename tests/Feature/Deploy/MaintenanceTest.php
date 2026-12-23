<?php

declare(strict_types=1);

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->directory = sys_get_temp_dir().'/deploy-maintenance-'.Str::uuid();
    File::makeDirectory($this->directory.'/storage/framework', recursive: true);
    $this->marker = $this->directory.'/storage/framework/update-in-progress';
    $this->downFile = $this->directory.'/storage/framework/down';
    $this->phpCalls = $this->directory.'/php-calls.log';
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/**
 * @param  array<string, string>  $environment
 */
function runDeployMaintenance(string $directory, string $command, array $environment = []): ProcessResult
{
    $stub = <<<'BASH'
        php() {
            local marker
            marker="$(cat storage/framework/update-in-progress 2>/dev/null || echo none)"
            printf '%s|%s\n' "$*" "$marker" >> php-calls.log
            if [[ -n ${PHP_FAILS:-} ]]; then
                return 1
            fi
            case "$*" in
                'artisan down'*) touch storage/framework/down ;;
                'artisan up') rm -f storage/framework/down ;;
            esac
        }
        BASH;

    return Process::path($directory)->env($environment)->run([
        'bash', '-c', 'set -euo pipefail; source "$1"; '.$stub."\n".$command.' || exit 3', '_', base_path('deploy/maintenance.sh'),
    ]);
}

/**
 * @return list<string>
 */
function deployPhpCalls(string $file): array
{
    if (! File::exists($file)) {
        return [];
    }

    return Str::of(File::get($file))->trim()->explode("\n")->all();
}

test('begin_update_maintenance records up before it puts an app that is up in maintenance mode', function (): void {
    $result = runDeployMaintenance($this->directory, 'begin_update_maintenance');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(File::get($this->marker))->toBe("up\n")
        ->and(File::exists($this->downFile))->toBeTrue()
        ->and(deployPhpCalls($this->phpCalls))->toBe(['artisan down --render=errors::503|up']);
});

test('begin_update_maintenance records down and runs no artisan command when the app is already in maintenance mode', function (): void {
    File::put($this->downFile, '{}');

    $result = runDeployMaintenance($this->directory, 'begin_update_maintenance');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(File::get($this->marker))->toBe("down\n")
        ->and(deployPhpCalls($this->phpCalls))->toBeEmpty();
});

test('begin_update_maintenance keeps the marker of an earlier run and runs no artisan command when the app is down', function (string $state): void {
    File::put($this->marker, $state."\n");
    File::put($this->downFile, '{}');

    $result = runDeployMaintenance($this->directory, 'begin_update_maintenance');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(File::get($this->marker))->toBe($state."\n")
        ->and(deployPhpCalls($this->phpCalls))->toBeEmpty();
})->with(['up', 'down']);

test('begin_update_maintenance keeps the marker of an earlier run and puts an app that is up in maintenance mode', function (string $state): void {
    File::put($this->marker, $state."\n");

    $result = runDeployMaintenance($this->directory, 'begin_update_maintenance');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(File::get($this->marker))->toBe($state."\n")
        ->and(File::exists($this->downFile))->toBeTrue()
        ->and(deployPhpCalls($this->phpCalls))->toBe(["artisan down --render=errors::503|{$state}"]);
})->with(['up', 'down']);

test('the maintenance functions stop before any change when the marker holds neither up nor down', function (string $command, string $contents, bool $down): void {
    File::put($this->marker, $contents);
    if ($down) {
        File::put($this->downFile, '{}');
    }

    $result = runDeployMaintenance($this->directory, $command);

    expect($result->failed())->toBeTrue()
        ->and($result->errorOutput())->toContain('storage/framework/update-in-progress')
        ->and($result->errorOutput())->toContain('up or down')
        ->and(File::get($this->marker))->toBe($contents)
        ->and(File::exists($this->downFile))->toBe($down)
        ->and(deployPhpCalls($this->phpCalls))->toBeEmpty();
})->with([
    'begin, empty marker, app up' => ['begin_update_maintenance', '', false],
    'begin, another word, app up' => ['begin_update_maintenance', "maintenance\n", false],
    'begin, another word, app down' => ['begin_update_maintenance', "UP\n", true],
    'end, empty marker' => ['end_update_maintenance', '', true],
    'end, another word' => ['end_update_maintenance', "upp\n", true],
]);

test('end_update_maintenance brings the app up before it removes a marker that holds up', function (): void {
    File::put($this->marker, "up\n");
    File::put($this->downFile, '{}');

    $result = runDeployMaintenance($this->directory, 'end_update_maintenance');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(deployPhpCalls($this->phpCalls))->toBe(['artisan up|up'])
        ->and(File::exists($this->downFile))->toBeFalse()
        ->and(File::exists($this->marker))->toBeFalse();
});

test('end_update_maintenance keeps the marker when php artisan up fails', function (): void {
    File::put($this->marker, "up\n");
    File::put($this->downFile, '{}');

    $result = runDeployMaintenance($this->directory, 'end_update_maintenance', ['PHP_FAILS' => '1']);

    expect($result->failed())->toBeTrue()
        ->and(deployPhpCalls($this->phpCalls))->toBe(['artisan up|up'])
        ->and(File::get($this->marker))->toBe("up\n");
});

test('end_update_maintenance keeps the app in maintenance mode, tells how to bring it up, and removes a marker that holds down', function (): void {
    File::put($this->marker, "down\n");
    File::put($this->downFile, '{}');

    $result = runDeployMaintenance($this->directory, 'end_update_maintenance');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(deployPhpCalls($this->phpCalls))->toBeEmpty()
        ->and($result->errorOutput())->toContain('maintenance mode')
        ->and($result->errorOutput())->toContain('php artisan up')
        ->and(File::exists($this->downFile))->toBeTrue()
        ->and(File::exists($this->marker))->toBeFalse();
});

test('end_update_maintenance stops with a message when the marker is missing', function (): void {
    File::put($this->downFile, '{}');

    $result = runDeployMaintenance($this->directory, 'end_update_maintenance');

    expect($result->failed())->toBeTrue()
        ->and($result->errorOutput())->toContain('storage/framework/update-in-progress')
        ->and(deployPhpCalls($this->phpCalls))->toBeEmpty()
        ->and(File::exists($this->downFile))->toBeTrue();
});

test('begin_update_maintenance keeps the marker when php artisan down fails', function (): void {
    $result = runDeployMaintenance($this->directory, 'begin_update_maintenance', ['PHP_FAILS' => '1']);

    expect($result->failed())->toBeTrue()
        ->and(deployPhpCalls($this->phpCalls))->toBe(['artisan down --render=errors::503|up'])
        ->and(File::get($this->marker))->toBe("up\n");
});

test('report_update_marker names the recorded state for the stop message', function (string $state, string $message, string $absent): void {
    File::put($this->marker, $state."\n");

    $result = runDeployMaintenance($this->directory, 'report_update_marker');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toContain($message)
        ->and($result->errorOutput())->not->toContain($absent);
})->with([
    'up' => ['up', 'the app was up', 'keeps it in maintenance mode'],
    'down' => ['down', 'the app was already in maintenance mode', 'brings it back up'],
]);

test('report_update_marker warns only for down that a rerun after php artisan up puts the app back in maintenance mode', function (string $state, bool $warned): void {
    File::put($this->marker, $state."\n");

    $result = runDeployMaintenance($this->directory, 'report_update_marker');

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(str_contains($result->errorOutput(), 'If you run php artisan up now, the next run of deploy/update.sh puts the app back in maintenance mode and keeps it there.'))->toBe($warned);
})->with([
    'up' => ['up', false],
    'down' => ['down', true],
]);

test('report_update_marker prints nothing and succeeds when there is no valid marker', function (?string $contents): void {
    if ($contents !== null) {
        File::put($this->marker, $contents);
    }

    $result = runDeployMaintenance($this->directory, 'report_update_marker');

    expect($result->successful())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toBeEmpty();
})->with([
    'no marker' => [null],
    'another word' => ["maintenance\n"],
]);
