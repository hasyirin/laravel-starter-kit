<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\LoadsMoreHost;
use Tests\Fixtures\Models\Note;
use Tests\Fixtures\Models\Notebook;

beforeEach(function (): void {
    Schema::create('fixture_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('notebook_id');
        $table->string('title');
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('fixture_notebooks', function (Blueprint $table): void {
        $table->id();
        $table->boolean('accepts_notes')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    Relation::morphMap(['notebook' => Notebook::class, 'note' => Note::class]);
});

function createLoadsMoreNotes(int $count, int $notebookId = 1): void
{
    foreach (range(1, $count) as $number) {
        Note::query()->create(['notebook_id' => $notebookId, 'title' => sprintf('Note %02d', $number)]);
    }
}

test('a list shows the first 10 records', function (): void {
    createLoadsMoreNotes(25);

    Livewire::test(LoadsMoreHost::class)
        ->assertSee('Note 10')
        ->assertDontSee('Note 11');
});

test('a page query parameter does not move the list', function (): void {
    createLoadsMoreNotes(25);

    Livewire::withQueryParams(['page' => 3])
        ->test(LoadsMoreHost::class)
        ->assertSee('Note 01')
        ->assertDontSee('Note 21');
});

test('a list of a relation shows 10 records of its parent, and then 10 more', function (): void {
    $notebook = Notebook::query()->create();
    $other = Notebook::query()->create();
    $other->notes()->create(['title' => 'Other']);
    createLoadsMoreNotes(25, $notebook->id);

    Livewire::test(LoadsMoreHost::class, ['notebook' => $notebook])
        ->assertSee('Note 10')
        ->assertDontSee('Note 11')
        ->assertDontSee('Other')
        ->call('loadMore')
        ->assertSee('Note 20')
        ->assertDontSee('Note 21')
        ->assertDontSee('Other');
});

test('load more shows 10 more records', function (): void {
    createLoadsMoreNotes(25);

    Livewire::test(LoadsMoreHost::class)
        ->call('loadMore')
        ->assertSee('Note 20')
        ->assertDontSee('Note 21');
});

test('a list with 11 records knows that more exist, and a list with 10 does not', function (): void {
    createLoadsMoreNotes(10);

    Livewire::test(LoadsMoreHost::class)->assertDontSee('More records exist');

    Note::query()->create(['notebook_id' => 1, 'title' => 'Note 11']);

    Livewire::test(LoadsMoreHost::class)->assertSee('More records exist');
});

test('the list runs no count query', function (): void {
    createLoadsMoreNotes(25);
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query->sql));

    Livewire::test(LoadsMoreHost::class)->call('loadMore');

    expect($queries)->not->toBeEmpty()
        ->and($queries->filter(fn (string $sql): bool => str($sql)->lower()->contains('count(')))->toBeEmpty();
});

test('a change to a filter property shows the first 10 records again', function (string $property): void {
    createLoadsMoreNotes(25);

    Livewire::test(LoadsMoreHost::class)
        ->call('loadMore')
        ->set($property, 'open')
        ->assertSee('Note 10')
        ->assertDontSee('Note 11');
})->with(['search', 'filters.status']);

test('a change to another property keeps the loaded records', function (): void {
    createLoadsMoreNotes(25);

    Livewire::test(LoadsMoreHost::class)
        ->call('loadMore')
        ->set('searchable', 'open')
        ->assertSee('Note 20');
});

test('the browser cannot set the limit', function (): void {
    Livewire::test(LoadsMoreHost::class)->set('loadLimit', 500);
})->throws(CannotUpdateLockedPropertyException::class);

test('a method of the page can reset the list', function (): void {
    createLoadsMoreNotes(25);

    Livewire::test(LoadsMoreHost::class)
        ->call('loadMore')
        ->call('clearFilters')
        ->assertSee('Note 10')
        ->assertDontSee('Note 11');
});
