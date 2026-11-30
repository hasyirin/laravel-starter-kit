<?php

declare(strict_types=1);

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->directory = sys_get_temp_dir().'/deploy-env-'.Str::uuid();
    File::makeDirectory($this->directory);
    $this->envFile = $this->directory.'/.env';
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/**
 * @param  list<string>  $arguments
 * @param  array<string, string|false>  $environment
 */
function runDeployEnv(string $command, array $arguments, array $environment = []): ProcessResult
{
    return Process::env(['APP_ENV' => false, ...$environment])->run([
        'bash', '-c', 'set -euo pipefail; source "$1"; '.$command, '_', base_path('deploy/env.sh'), ...$arguments,
    ]);
}

test('resolve_app_env reads APP_ENV from .env in each form that Laravel reads', function (string $contents, string $expected): void {
    File::put($this->envFile, $contents);

    $result = runDeployEnv('resolve_app_env "$2"', [$this->envFile]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBe($expected."\n");
})->with([
    'plain production' => ["APP_NAME=Kit\nAPP_ENV=production\n", 'production'],
    'double quotes' => ["APP_ENV=\"staging\"\n", 'staging'],
    'single quotes' => ["APP_ENV='staging'\n", 'staging'],
    'spaces around the equals sign' => ["APP_ENV = staging\n", 'staging'],
    'trailing spaces' => ["APP_ENV=staging   \n", 'staging'],
    'inline comment' => ["APP_ENV=staging # note\n", 'staging'],
    'comment right after the value' => ["APP_ENV=staging#note\n", 'staging'],
    'double quotes and a comment' => ["APP_ENV=\"staging\" # note\n", 'staging'],
    'single quotes and a comment right after them' => ["APP_ENV='staging'#note\n", 'staging'],
    'no final newline' => ["APP_NAME=Kit\nAPP_ENV=staging", 'staging'],
    'a longer key that starts with APP_ENV' => ["APP_ENVIRONMENT=x\nAPP_ENV=staging\nAPP_ENVIRONMENT=y\n", 'staging'],
    'CRLF line ending' => ["APP_NAME=Kit\r\nAPP_ENV=staging\r\n", 'staging'],
    'export prefix' => ["export APP_ENV=staging\n", 'staging'],
    'local' => ["APP_ENV=local\n", 'local'],
    'testing' => ["APP_ENV=testing\n", 'testing'],
    'commented line next to a real line' => ["#APP_ENV=production\nAPP_ENV=staging\n", 'staging'],
]);

test('resolve_app_env stops with a message when .env has no usable APP_ENV', function (string $contents, string $message): void {
    File::put($this->envFile, $contents);

    $result = runDeployEnv('resolve_app_env "$2"', [$this->envFile]);

    expect($result->failed())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toContain($message)
        ->and($result->errorOutput())->toContain('run the script again');
})->with([
    'only a commented line' => ["#APP_ENV=production\n", 'has no APP_ENV line'],
    'no line' => ["APP_NAME=Kit\n", 'has no APP_ENV line'],
    'empty value' => ["APP_ENV=\n", 'APP_ENV is empty'],
    'empty quotes' => ["APP_ENV=\"\"\n", 'APP_ENV is empty'],
    'two lines' => ["APP_ENV=production\nAPP_ENV=staging\n", 'more than one APP_ENV line'],
    'a space in the value' => ["APP_ENV=\"my staging\"\n", 'Cannot read APP_ENV'],
    'a shell character in the value' => ["APP_ENV=sta\$ging\n", 'Cannot read APP_ENV'],
    'capitalized production' => ["APP_ENV=Production\n", 'production in lower case'],
    'upper case production' => ["APP_ENV=PRODUCTION\n", 'production in lower case'],
]);

test('resolve_app_env stops with only its own message when the env file does not exist', function (): void {
    $result = runDeployEnv('resolve_app_env "$2"', [$this->envFile]);

    expect($result->failed())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toContain('has no APP_ENV line')
        ->and($result->errorOutput())->not->toContain('No such file');
});

test('resolve_app_env stops and names both values when the shell exports a different APP_ENV', function (): void {
    File::put($this->envFile, "APP_ENV=production\n");

    $result = runDeployEnv('resolve_app_env "$2"', [$this->envFile], ['APP_ENV' => 'staging']);

    expect($result->failed())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toContain('staging')
        ->and($result->errorOutput())->toContain('production')
        ->and($result->errorOutput())->toContain('run the script again');
});

test('resolve_app_env stops when the shell exports an empty APP_ENV, which Laravel uses instead of .env', function (): void {
    File::put($this->envFile, "APP_ENV=production\n");

    $result = runDeployEnv('resolve_app_env "$2"', [$this->envFile], ['APP_ENV' => '']);

    expect($result->failed())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toContain('exports an empty APP_ENV')
        ->and($result->errorOutput())->toContain('APP_ENV=production')
        ->and($result->errorOutput())->toContain('unset APP_ENV')
        ->and($result->errorOutput())->toContain('run the script again');
});

test('resolve_app_env accepts a shell APP_ENV that matches .env', function (): void {
    File::put($this->envFile, "APP_ENV=staging\n");

    $result = runDeployEnv('resolve_app_env "$2"', [$this->envFile], ['APP_ENV' => 'staging']);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBe("staging\n");
});

test('composer_dev_flags gives --no-dev for production and no argument for any other environment', function (string $environment, string $expected): void {
    $result = runDeployEnv('mapfile -t flags < <(composer_dev_flags "$2"); set -- "${flags[@]}"; echo "$#:$*"', [$environment]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBe($expected."\n");
})->with([
    'production' => ['production', '1:--no-dev'],
    'staging' => ['staging', '0:'],
    'local' => ['local', '0:'],
]);

test('debug_on mirrors the boolean cast of APP_DEBUG', function (?string $line, bool $on): void {
    File::put($this->envFile, "APP_ENV=staging\n".($line === null ? '' : $line."\n"));

    $result = runDeployEnv('if debug_on "$2"; then echo on; else echo off; fi', [$this->envFile]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBe(($on ? 'on' : 'off')."\n");
})->with([
    'true' => ['APP_DEBUG=true', true],
    'quoted true' => ['APP_DEBUG="true"', true],
    'one' => ['APP_DEBUG=1', true],
    'false' => ['APP_DEBUG=false', false],
    'upper case false' => ['APP_DEBUG=FALSE', false],
    'false in parentheses' => ['APP_DEBUG=(false)', false],
    'zero' => ['APP_DEBUG=0', false],
    'null' => ['APP_DEBUG=null', false],
    'quoted false and a comment' => ['APP_DEBUG="false" # off', false],
    'quoted true and a comment' => ['APP_DEBUG="true" # on', true],
    'two lines, the last one false' => ["APP_DEBUG=true\nAPP_DEBUG=false", false],
    'two lines, the last one true' => ["APP_DEBUG=false\nAPP_DEBUG=true", true],
    'empty' => ['APP_DEBUG=', false],
    'missing line' => [null, false],
]);

test('debugbar_visible is true when debug is on and DEBUGBAR_ENABLED is missing, null or truthy', function (string $lines, bool $visible): void {
    File::put($this->envFile, $lines);

    $result = runDeployEnv('if debugbar_visible "$2"; then echo visible; else echo hidden; fi', [$this->envFile]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBe(($visible ? 'visible' : 'hidden')."\n");
})->with([
    'debug on, no DEBUGBAR_ENABLED' => ["APP_DEBUG=true\n", true],
    'debug on, DEBUGBAR_ENABLED=null' => ["APP_DEBUG=true\nDEBUGBAR_ENABLED=null\n", true],
    'debug on, DEBUGBAR_ENABLED=true' => ["APP_DEBUG=true\nDEBUGBAR_ENABLED=true\n", true],
    'debug on, DEBUGBAR_ENABLED=false' => ["APP_DEBUG=true\nDEBUGBAR_ENABLED=false\n", false],
    'debug on, DEBUGBAR_ENABLED empty' => ["APP_DEBUG=true\nDEBUGBAR_ENABLED=\n", false],
    'debug off, DEBUGBAR_ENABLED=true' => ["APP_DEBUG=false\nDEBUGBAR_ENABLED=true\n", false],
    'debug missing' => ["APP_ENV=staging\n", false],
]);

test('warn_debug warns outside production when debug is on', function (): void {
    File::put($this->envFile, "APP_ENV=staging\nAPP_DEBUG=true\nDEBUGBAR_ENABLED=false\n");

    $result = runDeployEnv('warn_debug staging "$2"', [$this->envFile]);

    expect($result->successful())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toContain('WARNING')
        ->and($result->errorOutput())->toContain('APP_DEBUG=false')
        ->and($result->errorOutput())->not->toContain('DEBUGBAR_ENABLED');
});

test('warn_debug also names DEBUGBAR_ENABLED when Debugbar is visible', function (): void {
    File::put($this->envFile, "APP_ENV=staging\nAPP_DEBUG=true\n");

    $result = runDeployEnv('warn_debug staging "$2"', [$this->envFile]);

    expect($result->successful())->toBeTrue()
        ->and($result->errorOutput())->toContain('APP_DEBUG=false')
        ->and($result->errorOutput())->toContain('DEBUGBAR_ENABLED=false');
});

test('warn_debug leaves out Debugbar in the testing environment, where Debugbar never runs', function (): void {
    File::put($this->envFile, "APP_ENV=testing\nAPP_DEBUG=true\n");

    $result = runDeployEnv('warn_debug testing "$2"', [$this->envFile]);

    expect($result->successful())->toBeTrue()
        ->and($result->errorOutput())->toContain('APP_DEBUG=false')
        ->and($result->errorOutput())->not->toContain('DEBUGBAR_ENABLED');
});

test('warn_debug prints nothing in production or when debug is off', function (string $environment, string $contents): void {
    File::put($this->envFile, $contents);

    $result = runDeployEnv('warn_debug "$2" "$3"', [$environment, $this->envFile]);

    expect($result->successful())->toBeTrue()
        ->and($result->output())->toBeEmpty()
        ->and($result->errorOutput())->toBeEmpty();
})->with([
    'production with debug on' => ['production', "APP_ENV=production\nAPP_DEBUG=true\n"],
    'staging with debug off' => ['staging', "APP_ENV=staging\nAPP_DEBUG=false\n"],
    'staging without APP_DEBUG' => ['staging', "APP_ENV=staging\n"],
]);
