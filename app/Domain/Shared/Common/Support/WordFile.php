<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Support;

use Illuminate\Http\Response;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class WordFile
{
    public function __construct(public string $name, #[SensitiveParameter] public string $content) {}

    public static function named(?string $name, string $fallback, #[SensitiveParameter] string $content): self
    {
        $slug = str($name ?? '')
            ->replace(['/', '\\'], '-')
            ->slug()
            ->value();

        return new self(($slug === '' ? $fallback : $slug).'.docx', $content);
    }

    public function download(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo $this->content;
        }, $this->name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    public function inline(): Response
    {
        return response($this->content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'inline; filename="'.$this->name.'"',
        ]);
    }
}
