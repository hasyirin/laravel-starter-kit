<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Actions\Rendering;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterView;
use App\Domain\Shared\Letter\Support\WordLetterType;
use App\Domain\Shared\Word\Actions\ConvertWordToPdf;
use App\Domain\User\Support\Preferences;
use Locale;
use SensitiveParameter;

class RenderLetter
{
    use Actionable;

    public function execute(LetterType $type, #[SensitiveParameter] LetterData $data, #[SensitiveParameter] LetterData $extra, LetterView $letter, bool $draft): string
    {
        if ($type instanceof WordLetterType) {
            return $this->word($type, $data, $extra, $letter, $draft);
        }

        return RenderPdf::make()
            ->execute($type->view(), ['data' => $data, 'extra' => $extra, 'letter' => $letter], new Preferences(config()->string('system.timezone'), $type->locale()), draft: $draft)
            ->generatePdfContent();
    }

    private function word(WordLetterType $type, #[SensitiveParameter] LetterData $data, #[SensitiveParameter] LetterData $extra, LetterView $letter, bool $draft): string
    {
        $document = FillLetterTemplate::make()->execute($type, $data, $extra, $letter);
        $pdf = ConvertWordToPdf::make()->execute($document->name, $document)->content;

        if (! $draft) {
            return $pdf;
        }

        $mark = (string) __('letters/letters.draft', locale: (string) Locale::getPrimaryLanguage($type->locale()));

        return StampDraftMark::make()->execute($pdf, $mark);
    }
}
