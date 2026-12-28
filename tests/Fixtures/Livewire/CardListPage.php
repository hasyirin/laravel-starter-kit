<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Component;
use App\Livewire\Concerns\LoadsMore;
use Illuminate\Contracts\Pagination\Paginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Tests\Fixtures\Models\Note;

#[Layout('layouts.guest')]
class CardListPage extends Component
{
    use LoadsMore;

    public string $search = '';

    /** @var list<string> */
    public array $selected = [];

    /**
     * @return Paginator<int, Note>
     */
    #[Computed]
    public function notes(): Paginator
    {
        return $this->loaded(Note::query()->where('title', 'like', "%{$this->search}%")->orderBy('id'));
    }

    /**
     * @return list<string>
     */
    protected function filterProperties(): array
    {
        return ['search'];
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div class="p-6">
                <x-card-list :has-more="$this->notes->hasMorePages()" label="Notes">
                    <x-slot:filters>
                        <x-input wire:model.live="search" aria-label="Search" />
                    </x-slot:filters>

                    @foreach ($this->notes->items() as $note)
                        <x-card-list.item wire:key="note-{{ $note->id }}">
                            <x-slot:checkbox>
                                <flux:checkbox wire:model="selected" value="{{ $note->id }}" aria-label="Select {{ $note->title }}" />
                            </x-slot:checkbox>
                            <x-slot:title>{{ $note->title }}</x-slot:title>
                            <x-slot:details>Note {{ $note->id }}</x-slot:details>
                            <x-slot:action>
                                <flux:button size="sm">Open</flux:button>
                            </x-slot:action>
                            @if ($note->id % 2 === 0)
                                <x-slot:menu>
                                    <flux:button size="sm" icon="ellipsis-vertical" aria-label="More" />
                                </x-slot:menu>
                            @endif
                        </x-card-list.item>
                    @endforeach
                </x-card-list>
            </div>
            BLADE;
    }
}
