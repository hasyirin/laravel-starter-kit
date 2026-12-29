<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Actions;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Common\Support\PdfFile;
use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Word\Contracts\WordEngine;
use InvalidArgumentException;
use SensitiveParameter;

final class ConvertWordToPdf
{
    use Actionable;

    public function execute(string $name, #[SensitiveParameter] WordFile ...$documents): PdfFile
    {
        throw_if($documents === [], InvalidArgumentException::class, 'Give at least one Word document to convert.');

        $contents = collect($documents)
            ->values()
            ->map(fn (#[SensitiveParameter] WordFile $document): string => $document->content);

        $pdf = resolve(WordEngine::class)->pdf([...$contents]);

        return PdfFile::named($name, 'document', $pdf);
    }
}
