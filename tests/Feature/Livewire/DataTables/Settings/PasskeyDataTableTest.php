<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\DataTables\Settings\PasskeyDataTable;
use App\Livewire\Settings\PasskeyModal;
use Filament\Actions\Testing\TestAction;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function createPasskeyFor(User $user, string $name = 'Laptop'): Passkey
{
    return $user->passkeys()->create([
        'name' => $name,
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
}

test('the table lists only the passkeys of the user', function (): void {
    $own = createPasskeyFor($this->user, 'Laptop');
    $other = createPasskeyFor(User::factory()->create(), 'Phone');

    Livewire::test(PasskeyDataTable::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other])
        ->assertSee('Laptop')
        ->assertDontSee('Phone');
});

test('the table shows the empty heading without passkeys', function (): void {
    Livewire::test(PasskeyDataTable::class)->assertSee(__('user/passkeys.empty.heading'));
});

test('create opens the passkey dialog', function (): void {
    Livewire::test(PasskeyDataTable::class)
        ->callAction(TestAction::make('create')->table())
        ->assertDispatchedTo(PasskeyModal::class, 'show');
});

test('remove deletes the passkey after a recent identity confirmation', function (): void {
    $passkey = createPasskeyFor($this->user);
    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(PasskeyDataTable::class)
        ->callAction(TestAction::make('remove')->table($passkey))
        ->assertNoRedirect();

    $this->assertModelMissing($passkey);
});

test('remove opens the identity confirmation dialog, keeps its own dialog, and keeps the passkey after the confirmation expires', function (): void {
    $passkey = createPasskeyFor($this->user);
    $this->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);
    $table = Livewire::test(PasskeyDataTable::class);

    $table->callAction(TestAction::make('remove')->table($passkey))
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $table->instance()->getId())
        ->assertNoRedirect()
        ->assertActionMounted(TestAction::make('remove')->table($passkey));

    $this->assertModelExists($passkey);
});

test('remove deletes the passkey after the identity confirmation with no second click', function (): void {
    $passkey = createPasskeyFor($this->user);
    $table = Livewire::test(PasskeyDataTable::class)->callAction(TestAction::make('remove')->table($passkey));

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $table->dispatch(IdentityConfirmationForm::event(), host: $table->instance()->getId())
        ->assertActionNotMounted();

    $this->assertModelMissing($passkey);
});

test('a confirmation event that the browser sends without an identity confirmation removes no passkey', function (): void {
    $passkey = createPasskeyFor($this->user);
    $table = Livewire::test(PasskeyDataTable::class)->callAction(TestAction::make('remove')->table($passkey));

    $table->dispatch(IdentityConfirmationForm::event(), host: $table->instance()->getId())
        ->assertActionMounted(TestAction::make('remove')->table($passkey));

    $this->assertModelExists($passkey);
});

test('the passkey of another user cannot be removed', function (): void {
    $passkey = createPasskeyFor(User::factory()->create());
    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(PasskeyDataTable::class)
        ->mountAction(TestAction::make('remove')->table($passkey))
        ->assertActionNotMounted()
        ->call('callMountedAction');

    $this->assertModelExists($passkey);
});

test('the table refreshes after the dialog adds a passkey', function (): void {
    $table = Livewire::test(PasskeyDataTable::class)->assertCountTableRecords(0);
    $passkey = createPasskeyFor($this->user);

    $table->dispatch(PasskeyModal::event())->assertCanSeeTableRecords([$passkey]);
});

test('a user with an unverified email goes to the verification page instead of the table', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    $this->actingAs(User::factory()->unverified()->create());

    Livewire::test(PasskeyDataTable::class)
        ->assertStatus(302)
        ->assertHeader('Location', route('verification.notice'));
});

test('remove deletes the same passkey after a confirmation outside the app, in a request after the return', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $passkey = createPasskeyFor($this->user, 'Laptop');
    $other = createPasskeyFor($this->user, 'Phone');
    $table = Livewire::test(PasskeyDataTable::class)->callAction(TestAction::make('remove')->table($passkey));

    $table->dispatch(IdentityConfirmationForm::redirectEvent(), host: $table->instance()->getId(), method: 'sso')
        ->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($table->snapshot['memo']['path']);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $returned = Livewire::test(PasskeyDataTable::class);

    $this->assertModelExists($passkey);

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertActionNotMounted();

    $this->assertModelMissing($passkey);
    $this->assertModelExists($other);
});
