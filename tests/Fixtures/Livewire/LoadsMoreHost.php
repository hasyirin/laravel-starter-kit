<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire;

use App\Livewire\Component;
use App\Livewire\Concerns\LoadsMore;
use Illuminate\Contracts\Pagination\Paginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Tests\Fixtures\Models\Note;
use Tests\Fixtures\Models\Notebook;

class LoadsMoreHost extends Component
{
    use LoadsMore;

    #[Locked]
    public ?Notebook $notebook = null;

    public string $search = '';

    /**
     * @var array<string, string>
     */
    public array $filters = [];

    public string $searchable = '';

    /**
     * @return Paginator<int, Note>
     */
    #[Computed]
    public function notes(): Paginator
    {
        $query = $this->notebook?->notes() ?? Note::query();

        return $this->loaded($query->orderBy('id'));
    }

    public function clearFilters(): void
    {
        $this->resetLoaded();
    }

    /**
     * @return list<string>
     */
    protected function filterProperties(): array
    {
        return ['search', 'filters'];
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @foreach ($this->notes->items() as $note)
                    <p>{{ $note->title }}</p>
                @endforeach

                @if ($this->notes->hasMorePages())
                    <span>More records exist</span>
                @endif
            </div>
            BLADE;
    }
}
