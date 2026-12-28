<?php

declare(strict_types=1);

use App\Domain\Shared\Geography\Models\Country;
use App\Livewire\Pages\Local\Examples\CardList;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Livewire\Livewire;

beforeEach(function (): void {
    Country::factory()
        ->count(25)
        ->sequence(fn (Sequence $sequence): array => [
            'code' => sprintf('C%02d', $sequence->index + 1),
            'name' => sprintf('Country %02d', $sequence->index + 1),
        ])
        ->create();
});

test('the example shows 10 countries and then 20 after load more', function (): void {
    Livewire::test(CardList::class)
        ->assertSee('Country 10')
        ->assertDontSee('Country 11')
        ->call('loadMore')
        ->assertSee('Country 20')
        ->assertDontSee('Country 21');
});

test('a search shows the first 10 matches again', function (): void {
    Livewire::test(CardList::class)
        ->call('loadMore')
        ->set('search', 'Country')
        ->assertSet('loadLimit', 10)
        ->assertSee('Country 10')
        ->assertDontSee('Country 11');
});
