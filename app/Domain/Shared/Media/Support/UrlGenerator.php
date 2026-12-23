<?php

declare(strict_types=1);

namespace App\Domain\Shared\Media\Support;

use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

class UrlGenerator extends DefaultUrlGenerator
{
    public function getUrl(): string
    {
        $parameters = collect(['media' => $this->media, 'conversion' => $this->conversion?->getName()])
            ->filter()
            ->all();

        return route('media.show', $parameters);
    }
}
