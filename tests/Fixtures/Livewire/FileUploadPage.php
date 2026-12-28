<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.guest')]
class FileUploadPage extends Component
{
    /** @var list<array{uuid: string, name: string, size: int, mime_type: string}> */
    public array $documents = [
        ['uuid' => 'contract', 'name' => 'contract.pdf', 'size' => 2048, 'mime_type' => 'application/pdf'],
        ['uuid' => 'letter', 'name' => 'letter.pdf', 'size' => 2048, 'mime_type' => 'application/pdf'],
    ];

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-file-upload label="Documents" wire:model="documents" :rules="['mimes:pdf,png']" multiple grid />
            </div>
            BLADE;
    }
}
