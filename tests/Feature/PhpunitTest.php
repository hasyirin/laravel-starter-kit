<?php

declare(strict_types=1);

test('phpunit.xml sets every test value as a server value, so the shell, a container or CI cannot replace it', function (): void {
    $phpunit = simplexml_load_file(base_path('phpunit.xml'));

    expect($phpunit->xpath('//php/server'))->not->toBeEmpty()
        ->and($phpunit->xpath('//php/env'))->toBeEmpty('Change each <env> line in phpunit.xml to <server>.');
});

test('phpunit.xml sets every queue name of .env.example to sync, so a test never puts a job on a real queue', function (): void {
    $phpunit = simplexml_load_file(base_path('phpunit.xml'));

    $names = str((string) file_get_contents(base_path('.env.example')))->matchAll('/^(\w*QUEUE_CONNECTION)=/m');
    $onSync = collect($phpunit->xpath('//php/server[@value="sync"]'))->map(fn (SimpleXMLElement $server): string => (string) $server['name']);

    expect($names)->not->toBeEmpty()
        ->and($names->diff($onSync)->values()->all())->toBe([], 'Set each of these names to sync in phpunit.xml.');
});

test('phpunit.pgsql.xml differs from phpunit.xml only in the DB lines', function (): void {
    $withoutDbLines = fn (string $file): array => str((string) file_get_contents(base_path($file)))
        ->explode("\n")
        ->reject(fn (string $line): bool => str_contains($line, 'DB_'))
        ->values()
        ->all();

    expect($withoutDbLines('phpunit.pgsql.xml'))->toBe($withoutDbLines('phpunit.xml'));
});

test('phpunit.pgsql.xml fixes the test database and sets every value of the connection, so the tests never read the database of .env', function (): void {
    $phpunit = simplexml_load_file(base_path('phpunit.pgsql.xml'));

    $servers = collect($phpunit->xpath('//php/server[starts-with(@name, "DB_")]'))
        ->mapWithKeys(fn (SimpleXMLElement $server): array => [(string) $server['name'] => (string) $server['value']]);
    $names = collect($phpunit->xpath('//php/*[starts-with(@name, "DB_")]'))->map(fn (SimpleXMLElement $variable): string => (string) $variable['name']);
    $read = str((string) file_get_contents(config_path('database.php')))->betweenFirst("'pgsql' => [", '],')->matchAll("/env\\('(DB_\\w+)'/");

    expect($servers->all())->toBe(['DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'kit_tests', 'DB_URL' => ''])
        ->and($read)->not->toBeEmpty()
        ->and($read->push('DB_CONNECTION')->diff($names)->values()->all())->toBe([], 'Set each of these names in phpunit.pgsql.xml.');
});
