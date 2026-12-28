<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Local\Examples;

use App\Domain\Shared\Geography\Models\Country;
use App\Livewire\Component;
use App\Livewire\Concerns\LoadsMore;
use Flux\Flux;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;

class CardList extends Component
{
    use LoadsMore;

    public string $search = '';

    /** @var list<string> */
    public array $selected = [];

    /**
     * @return Paginator<int, Country>
     */
    #[Computed]
    public function countries(): Paginator
    {
        return $this->loaded(
            Country::query()
                ->withCount('states')
                ->whereLike('name', "%{$this->search}%")
                ->orderBy('name')
                ->orderBy('id'),
        );
    }

    public function view(): void
    {
        Flux::toast(text: __('docs.examples.card_list.viewed'));
    }

    /**
     * @return list<string>
     */
    protected function filterProperties(): array
    {
        return ['search'];
    }

    public function render(): View
    {
        return view('livewire.pages.local.examples.card-list');
    }
}
