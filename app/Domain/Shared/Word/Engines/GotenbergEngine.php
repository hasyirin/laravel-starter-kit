<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Engines;

use App\Domain\Shared\Word\Contracts\WordEngine;
use App\Domain\Shared\Word\Exceptions\WordConversionFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SensitiveParameter;

final class GotenbergEngine implements WordEngine
{
    public function pdf(#[SensitiveParameter] array $documents): string
    {
        throw_if($documents === [], InvalidArgumentException::class, 'Give at least one Word document to convert.');

        $prefix = $this->setting('word.gotenberg.url') === '' ? 'laravel-pdf.gotenberg' : 'word.gotenberg';
        $url = $this->setting("{$prefix}.url");

        if ($url === '') {
            throw WordConversionFailed::make('Gotenberg', 'set word.gotenberg.url or laravel-pdf.gotenberg.url.');
        }

        $request = $this->authenticate(Http::timeout(config()->integer('word.timeout')), $prefix);

        collect($documents)
            ->values()
            ->each(fn (#[SensitiveParameter] string $document, int $index) => $request->attach('files', $document, str((string) $index)->padLeft(4, '0')->value().'.docx'));

        try {
            $response = $request->post(str($url)->rtrim('/')->append('/forms/libreoffice/convert')->value(), ['merge' => 'true']);
        } catch (ConnectionException $connectionException) {
            throw WordConversionFailed::make('Gotenberg', $connectionException->getMessage(), $connectionException);
        }

        if (! $response->successful()) {
            throw WordConversionFailed::make('Gotenberg', "it answered with HTTP status {$response->status()}.");
        }

        if (! str_starts_with($response->body(), '%PDF')) {
            throw WordConversionFailed::make('Gotenberg', 'the response is not a PDF.');
        }

        return $response->body();
    }

    private function authenticate(PendingRequest $request, string $prefix): PendingRequest
    {
        $username = $this->setting("{$prefix}.username");
        $password = $this->setting("{$prefix}.password");

        if ($username === '' || $password === '') {
            return $request;
        }

        return $request->withBasicAuth($username, $password);
    }

    private function setting(string $key): string
    {
        if (config($key) === null) {
            return '';
        }

        return config()->string($key);
    }
}
