<?php

declare(strict_types=1);

use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;
use Tests\Fixtures\Livewire\DataTables\ConfirmsIdentityUserDataTable;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('a table action that accepts a list of methods halts and opens the dialog with the list after a confirmation by another method', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);
    $table = Livewire::test(ConfirmsIdentityUserDataTable::class);

    $table->callAction(TestAction::make('touch')->table($this->user))
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $table->instance()->getId(), methods: ['two_factor', 'sso'])
        ->assertActionMounted(TestAction::make('touch')->table($this->user))
        ->assertSet('runs', 0);
});

test('a table action that accepts a list of methods runs after a confirmation by a method in the list', function (): void {
    $table = Livewire::test(ConfirmsIdentityUserDataTable::class)->callAction(TestAction::make('touch')->table($this->user));

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $table->dispatch(IdentityConfirmationForm::event(), host: $table->instance()->getId())->assertSet('runs', 1);
});
