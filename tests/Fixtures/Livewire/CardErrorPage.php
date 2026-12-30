<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.guest')]
class CardErrorPage extends Component
{
    public string $code = 'ab';

    public string $name = '';

    public string $inner = 'ab';

    public int $checks = 0;

    public function save(): void
    {
        $this->validate(['code' => 'size:3', 'inner' => 'size:3']);
    }

    public function saveInner(): void
    {
        $this->validate(['inner' => 'size:3']);
    }

    public function check(): void
    {
        $this->checks++;
        $this->resetErrorBag();
        $this->addError('code', "Check {$this->checks} failed.");
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div class="space-y-6 p-4">
                <x-card.group form wire:submit="save">
                    <x-card heading="Code" accordion>
                        <x-input label="Code" wire:model="code" />
                    </x-card>

                    <x-card heading="Name" accordion>
                        <x-input label="Name" wire:model.live="name" data-test="name" />
                    </x-card>

                    <x-card>
                        <x-slot:footer>
                            <flux:card.actions>
                                <flux:button type="submit" variant="primary" data-test="save">Save</flux:button>
                            </flux:card.actions>
                        </x-slot:footer>
                    </x-card>
                </x-card.group>

                <x-card heading="Inner" accordion>
                    <form wire:submit="saveInner" data-test="inner-form">
                        <x-input label="Inner" wire:model="inner" />
                    </form>
                </x-card>

                <flux:button wire:click="check" data-test="check">Check</flux:button>

                <span data-test="state">{{ $name }}|{{ $checks }}</span>
            </div>
            BLADE;
    }
}
