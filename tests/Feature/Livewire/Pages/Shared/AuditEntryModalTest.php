<?php

declare(strict_types=1);

use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\DescribedAuditEntryModal;
use Tests\Fixtures\Livewire\PlainAuditEntryModal;
use Tests\Fixtures\Models\Dossier;

beforeEach(function (): void {
    Schema::create('fixture_dossiers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->timestampsTz();
        $table->softDeletesTz();
    });

    Relation::morphMap(['dossier' => Dossier::class]);

    $this->actingAs(User::factory()->create());
    $this->entry = activity()->event('reminded')->withProperties(['count' => 3])->log('reminded');
});

test('an entry without changed fields shows the description of the modal', function (): void {
    Livewire::test(DescribedAuditEntryModal::class)
        ->call('show', $this->entry->id)
        ->assertSeeHtml('Sent &lt;b&gt;3&lt;/b&gt; reminders.')
        ->assertDontSee('No fields changed.');
});

test('an entry without changed fields shows that no field changed when the modal gives no description', function (): void {
    Livewire::test(PlainAuditEntryModal::class)
        ->call('show', $this->entry->id)
        ->assertSee('No fields changed.');
});

test('an entry with changed fields shows its changes, not the description', function (): void {
    $entry = activity()->event('reminded')->withProperties(['count' => 3])->log('reminded');
    $entry->attribute_changes = collect(['old' => ['name' => 'Alpha'], 'attributes' => ['name' => 'Beta']]);
    $entry->save();

    Livewire::test(DescribedAuditEntryModal::class)
        ->call('show', $entry->id)
        ->assertSee('Alpha')
        ->assertSee('Beta')
        ->assertDontSee('Sent')
        ->assertDontSee('No fields changed.');
});

test('an entry shows the name that its model gives the event', function (): void {
    $user = User::factory()->create(['name' => 'Ada Lovelace']);
    $this->actingAs($user);
    $entry = activity()->performedOn(Dossier::query()->create(['name' => 'Case file']))->event('sealed')->log('closed for good');

    Livewire::test(PlainAuditEntryModal::class)
        ->call('show', $entry->id)
        ->assertSeeInOrder(['Dossier Case file', 'Sealed', 'Ada Lovelace'])
        ->assertDontSee('closed for good');
});
