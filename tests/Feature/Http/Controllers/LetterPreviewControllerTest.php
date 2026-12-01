<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\Fixtures\Support\PrintedNoticeLetter;
use Tests\Fixtures\Support\RestrictedNoticeLetter;
use Tests\Fixtures\Support\WordNoticeLetter;
use Tests\Fixtures\Word\FakeWordEngine;

beforeEach(function (): void {
    config(['system.locale' => 'en-MY']);
    $this->seed(PermissionSeeder::class);
    Pdf::fake();
    config(['system.letters.types' => ['printed' => PrintedNoticeLetter::class]]);
    $this->letter = Letter::factory()->ofType('printed')->create(['extra' => ['remark' => 'Reminder']]);
    $this->user = User::factory()->create();
});

test('a guest cannot preview', function (): void {
    $this->get(route('letters.preview', $this->letter))->assertRedirect();
});

test('a user who cannot print the letter gets a 403', function (): void {
    $this->actingAs($this->user)->get(route('letters.preview', $this->letter))->assertForbidden();
});

test('a user who can view the source previews the letter as a pdf', function (): void {
    grantPermissions($this->user, 'internal.controls.organizations.view');

    $response = $this->actingAs($this->user)->get(route('letters.preview', $this->letter));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline');
    Pdf::assertSee('Draft');
    expect($this->letter->fresh()?->reference_number)->toBeNull();
});

test('a user who can view the source gets a 403 for a letter type that is not allowed for the user', function (): void {
    config(['system.letters.types' => ['restricted' => RestrictedNoticeLetter::class]]);
    grantPermissions($this->user, 'internal.controls.organizations.view');
    $letter = Letter::factory()->ofType('restricted')->create();

    $this->actingAs($this->user)->get(route('letters.preview', $letter))->assertForbidden();
});

test('a letter that cannot be printed shows the messages with a 422 and no redirect', function (): void {
    grantPermissions($this->user, 'internal.controls.organizations.view');
    $this->letter->update(['extra' => ['remark' => 'Reminder', 'stamp' => (string) str()->uuid()]]);

    $this->actingAs($this->user)
        ->get(route('letters.preview', $this->letter))
        ->assertUnprocessable()
        ->assertSee(__('letters/letters.data_unreadable'));
});

test('a missing letter gets a 404', function (): void {
    $this->actingAs($this->user)->get(route('letters.preview', 0))->assertNotFound();
});

test('a user can preview 30 times a minute', function (): void {
    grantPermissions($this->user, 'internal.controls.organizations.view');
    $this->actingAs($this->user);

    foreach (range(1, 30) as $attempt) {
        $this->get(route('letters.preview', $this->letter))->assertOk();
    }

    $this->get(route('letters.preview', $this->letter))->assertTooManyRequests();
});

test('a Word letter previews inline as a pdf with the draft mark and the same throttle', function (): void {
    config(['system.letters.types' => ['word' => WordNoticeLetter::class]]);
    FakeWordEngine::bind();
    grantPermissions($this->user, 'internal.controls.organizations.view');
    $organization = Organization::factory()->create();
    $letter = Letter::factory()->ofType('word')->create(['source_type' => $organization->getMorphClass(), 'source_id' => $organization->id, 'extra' => ['remark' => 'Reminder']]);
    $this->actingAs($this->user);

    $response = $this->get(route('letters.preview', $letter));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')
        ->and($response->getContent())->toContain('(DRAFT) Tj')
        ->and($letter->fresh()?->reference_number)->toBeNull();

    foreach (range(2, 30) as $attempt) {
        $this->get(route('letters.preview', $letter))->assertOk();
    }

    $this->get(route('letters.preview', $letter))->assertTooManyRequests();
});
