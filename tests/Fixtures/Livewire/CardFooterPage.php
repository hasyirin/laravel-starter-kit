<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.guest')]
class CardFooterPage extends Component
{
    public function render(): string
    {
        return <<<'BLADE'
            <div class="p-4">
                <x-card heading="Footer">
                    <x-slot:actions>
                        <flux:button size="sm" data-test="header-action">Edit</flux:button>
                    </x-slot:actions>

                    <flux:text>Body</flux:text>

                    <x-slot:footer>
                        <flux:card.actions>
                            <flux:tooltip content="Copies the record">
                                <flux:button data-test="tooltip-button">Copy</flux:button>
                            </flux:tooltip>

                            <flux:modal.trigger name="card-footer-dialog">
                                <flux:button data-test="trigger-button">Open</flux:button>
                            </flux:modal.trigger>

                            <flux:modal name="card-footer-dialog">
                                <flux:button data-test="dialog-button">Confirm</flux:button>
                            </flux:modal>

                            <flux:button.group data-test="group">
                                <flux:button variant="primary" data-test="group-button">Save</flux:button>
                                <flux:button variant="primary" icon="chevron-down" data-test="group-chevron" />
                            </flux:button.group>
                        </flux:card.actions>
                    </x-slot:footer>
                </x-card>
            </div>
            BLADE;
    }
}
