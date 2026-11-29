<?php

declare(strict_types=1);

use App\Domain\Shared\Word\Engines\GotenbergEngine;
use App\Domain\Shared\Word\Exceptions\WordConversionFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const GOTENBERG_PDF = "%PDF-1.4\n%%EOF";

beforeEach(function (): void {
    config([
        'word.timeout' => 30,
        'word.gotenberg' => ['url' => null, 'username' => null, 'password' => null],
        'laravel-pdf.gotenberg' => ['url' => null, 'username' => null, 'password' => null],
    ]);
});

function gotenbergBasicAuth(string $username, string $password): string
{
    return 'Basic '.base64_encode($username.':'.$password);
}

test('gotenberg sends the documents to the LibreOffice route with merge and ordered names', function (): void {
    config(['word.gotenberg.url' => 'http://word.test/']);
    Http::fake(['*' => Http::response(GOTENBERG_PDF)]);

    $pdf = resolve(GotenbergEngine::class)->pdf(['first', 'second']);

    expect($pdf)->toBe(GOTENBERG_PDF);
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $files = collect($request->data())->where('name', 'files')->values();

        return $request->method() === 'POST'
            && $request->url() === 'http://word.test/forms/libreoffice/convert'
            && $request->hasFile('merge', 'true')
            && $files->pluck('filename')->all() === ['0000.docx', '0001.docx']
            && $files->pluck('contents')->all() === ['first', 'second'];
    });
});

test('gotenberg uses the configured timeout', function (): void {
    config(['word.gotenberg.url' => 'http://word.test', 'word.timeout' => 45]);
    $timeouts = collect();
    Http::fake(function (Request $request, array $options) use ($timeouts) {
        $timeouts->push($options['timeout'] ?? null);

        return Http::response(GOTENBERG_PDF);
    });

    resolve(GotenbergEngine::class)->pdf(['first']);

    expect($timeouts->all())->toBe([45]);
});

test('gotenberg uses the laravel-pdf URL and credentials when word has no URL', function (): void {
    config(['laravel-pdf.gotenberg' => ['url' => 'http://pdf.test', 'username' => 'pdf-user', 'password' => 'pdf-secret']]);
    Http::fake(['*' => Http::response(GOTENBERG_PDF)]);

    resolve(GotenbergEngine::class)->pdf(['first']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://pdf.test/forms/libreoffice/convert'
        && $request->hasHeader('Authorization', gotenbergBasicAuth('pdf-user', 'pdf-secret')));
});

test('gotenberg uses the laravel-pdf URL and credentials when the word URL is an empty string', function (): void {
    config([
        'word.gotenberg' => ['url' => '', 'username' => 'word-user', 'password' => 'word-secret'],
        'laravel-pdf.gotenberg' => ['url' => 'http://pdf.test', 'username' => 'pdf-user', 'password' => 'pdf-secret'],
    ]);
    Http::fake(['*' => Http::response(GOTENBERG_PDF)]);

    resolve(GotenbergEngine::class)->pdf(['first']);

    $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
    expect($requests)->toHaveCount(1)
        ->and($requests[0]->url())->toBe('http://pdf.test/forms/libreoffice/convert')
        ->and($requests[0]->header('Authorization'))->toBe([gotenbergBasicAuth('pdf-user', 'pdf-secret')]);
});

test('gotenberg uses only its own credentials when word has a URL', function (): void {
    config([
        'word.gotenberg.url' => 'http://word.test',
        'laravel-pdf.gotenberg' => ['url' => 'http://pdf.test', 'username' => 'pdf-user', 'password' => 'pdf-secret'],
    ]);
    Http::fake(['*' => Http::response(GOTENBERG_PDF)]);

    resolve(GotenbergEngine::class)->pdf(['first']);

    config(['word.gotenberg.username' => 'word-user', 'word.gotenberg.password' => 'word-secret']);

    resolve(GotenbergEngine::class)->pdf(['first']);

    $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
    expect($requests)->toHaveCount(2)
        ->and($requests[0]->url())->toBe('http://word.test/forms/libreoffice/convert')
        ->and($requests[0]->hasHeader('Authorization'))->toBeFalse()
        ->and($requests[1]->header('Authorization'))->toBe([gotenbergBasicAuth('word-user', 'word-secret')]);
});

test('gotenberg sends no basic auth when a credential is missing', function (?string $username, ?string $password): void {
    config(['word.gotenberg' => ['url' => 'http://word.test', 'username' => $username, 'password' => $password]]);
    Http::fake(['*' => Http::response(GOTENBERG_PDF)]);

    resolve(GotenbergEngine::class)->pdf(['first']);

    Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
})->with([
    'no username' => [null, 'word-secret'],
    'no password' => ['word-user', null],
    'empty password' => ['word-user', ''],
]);

test('gotenberg refuses an empty list of documents', function (): void {
    config(['word.gotenberg.url' => 'http://word.test']);
    Http::fake();

    expect(fn (): string => resolve(GotenbergEngine::class)->pdf([]))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});

test('gotenberg fails on a response that is not successful', function (): void {
    config(['word.gotenberg.url' => 'http://word.test']);
    Http::fake(['*' => Http::response('bad', 500)]);

    expect(fn (): string => resolve(GotenbergEngine::class)->pdf(['secret document']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getMessage())->toContain('Gotenberg')
                ->toContain('500')
                ->not->toContain('secret document');
        });
});

test('gotenberg fails on a connection error', function (): void {
    config(['word.gotenberg.url' => 'http://word.test']);
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn (): string => resolve(GotenbergEngine::class)->pdf(['first']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getPrevious())->toBeInstanceOf(ConnectionException::class);
        });
});

test('gotenberg fails when the body is not a PDF', function (): void {
    config(['word.gotenberg.url' => 'http://word.test']);
    Http::fake(['*' => Http::response('not a pdf')]);

    expect(fn (): string => resolve(GotenbergEngine::class)->pdf(['first']))->toThrow(WordConversionFailed::class);
});

test('gotenberg fails when no URL is configured', function (): void {
    Http::fake();

    expect(fn (): string => resolve(GotenbergEngine::class)->pdf(['first']))->toThrow(WordConversionFailed::class);
    Http::assertNothingSent();
});
