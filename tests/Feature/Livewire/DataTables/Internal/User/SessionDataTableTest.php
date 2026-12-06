<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserSession;
use App\Domain\User\Support\IdentityConfirmation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\DataTables\Internal\User\SessionDataTable;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    Livewire::withoutLazyLoading();
    $this->seed(PermissionSeeder::class);

    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-sessions');
    $this->current = UserSession::factory()->forUser($this->actor)->create();
    $this->actingAs($this->actor)->withSession([UserSession::SESSION_KEY => $this->current->id]);

    $this->subject = User::factory()->create();
});

function sessionTable(User $user): Testable
{
    return Livewire::withoutLazyLoading()->test(SessionDataTable::class, ['user' => $user]);
}

test('the sessions tab lists only the live sessions that the user owns', function (): void {
    $own = UserSession::factory()->forUser($this->subject)->create();
    $asImpersonator = UserSession::factory()->impersonatedBy($this->subject)->create();
    $impersonated = UserSession::factory()->forUser($this->subject)->impersonatedBy(User::factory()->create())->create();
    $idle = UserSession::factory()->forUser($this->subject)->create(['last_activity_at' => now()->subMinutes(config()->integer('session.lifetime') + 2)]);

    sessionTable($this->subject)
        ->assertCanSeeTableRecords([$own, $asImpersonator])
        ->assertCanNotSeeTableRecords([$impersonated, $idle, $this->current]);
});

test('the sessions tab needs update-sessions', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.update-sessions');

    sessionTable($this->subject)->assertForbidden();
});

test('the sessions tab cannot reach a user with bypass-authorization', function (): void {
    grantPermissions($this->subject, config()->string('system.permissions.bypass-authorization'));

    sessionTable($this->subject)->assertForbidden();
});

test('end and end all open the identity confirmation dialog first and keep the sessions', function (string $action): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $testAction = $action === 'end' ? TestAction::make('end')->table($session) : TestAction::make('endAll')->table();
    $table = sessionTable($this->subject);

    $table->callAction($testAction)
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $table->instance()->getId())
        ->assertNoRedirect()
        ->assertActionMounted($testAction);

    $this->assertModelExists($session);
})->with(['end', 'endAll']);

test('end and end all run after the identity confirmation with no second click', function (string $action): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $testAction = $action === 'end' ? TestAction::make('end')->table($session) : TestAction::make('endAll')->table();
    $table = sessionTable($this->subject)->callAction($testAction);

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $table->dispatch(IdentityConfirmationForm::event(), host: $table->instance()->getId())
        ->assertActionNotMounted();

    $this->assertModelMissing($session);
})->with(['end', 'endAll']);

test('an action after the identity confirmation is refused when the permission is gone', function (string $action): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $testAction = $action === 'end' ? TestAction::make('end')->table($session) : TestAction::make('endAll')->table();
    $table = sessionTable($this->subject)->callAction($testAction);

    IdentityConfirmation::record(ConfirmationMethod::Password);
    revokePermissions($this->actor, 'internal.controls.users.update-sessions');

    $table->dispatch(IdentityConfirmationForm::event(), host: $table->instance()->getId())
        ->assertForbidden();

    $this->assertModelExists($session);
})->with(['end', 'endAll']);

test('after identity confirmation, end ends the session with the staff member as the one who ended it', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $session = UserSession::factory()->forUser($this->subject)->create();

    sessionTable($this->subject)->callAction(TestAction::make('end')->table($session));

    $this->assertModelMissing($session);
    expect(SignInEntry::query()->where('event', SignInEvent::SessionEnded)->sole()->ended_by_id)->toBe($this->actor->id);
});

test('end all ends the sessions of the user and leaves an impersonation of the user', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $sessions = UserSession::factory()->forUser($this->subject)->count(2)->create();
    $impersonation = UserSession::factory()->forUser($this->subject)->impersonatedBy(User::factory()->create())->create();

    sessionTable($this->subject)->callAction(TestAction::make('endAll')->table());

    $sessions->each(fn (UserSession $session) => $this->assertModelMissing($session));
    $this->assertModelExists($impersonation);
    $this->assertModelExists($this->current);
});

test('end all on your own page keeps the current session', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $other = UserSession::factory()->forUser($this->actor)->create();

    sessionTable($this->actor)
        ->assertActionHidden(TestAction::make('end')->table($this->current))
        ->callAction(TestAction::make('endAll')->table());

    $this->assertModelMissing($other);
    $this->assertModelExists($this->current);
});

test('an action is refused after the permission is gone', function (string $action): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $session = UserSession::factory()->forUser($this->subject)->create();
    $testAction = $action === 'end' ? TestAction::make('end')->table($session) : TestAction::make('endAll')->table();
    $table = sessionTable($this->subject);
    revokePermissions($this->actor, 'internal.controls.users.update-sessions');

    $table->callAction($testAction)->assertForbidden();

    $this->assertModelExists($session);
})->with(['end', 'endAll']);

test('a session that the user does not own cannot be ended', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $session = UserSession::factory()->create();

    sessionTable($this->subject)
        ->mountAction(TestAction::make('end')->table($session))
        ->assertActionNotMounted()
        ->call('callMountedAction');

    $this->assertModelExists($session);
});

test('end all says that all sessions of another user end, and on your own page that the other sessions end', function (User $user, string $key): void {
    $action = sessionTable($user)
        ->mountAction(TestAction::make('endAll')->table())
        ->instance()
        ->getMountedAction();

    expect($action->getLabel())->toBe(__("user/sessions.{$key}.button"))
        ->and($action->getModalHeading())->toBe(__("user/sessions.{$key}.heading"))
        ->and($action->getModalDescription())->toBe(__("user/sessions.{$key}.description"));
})->with([
    'another user' => fn (): array => [test()->subject, 'end_all_of_user'],
    'your own page' => fn (): array => [test()->actor, 'end_all'],
]);

function leaveSessionTableForConfirmation(User $user, TestAction $testAction): string
{
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $table = sessionTable($user)->callAction($testAction);

    $table->dispatch(IdentityConfirmationForm::redirectEvent(), host: $table->instance()->getId(), method: 'sso')
        ->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($table->snapshot['memo']['path']);

    return $table->snapshot['memo']['path'];
}

test('end runs for the same session and end all for the same user after a confirmation outside the app, in a request after the return', function (string $action): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $other = UserSession::factory()->forUser($this->subject)->create();
    $testAction = $action === 'end' ? TestAction::make('end')->table($session) : TestAction::make('endAll')->table();
    leaveSessionTableForConfirmation($this->subject, $testAction);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $returned = sessionTable($this->subject)->assertActionNotMounted();

    $this->assertModelExists($session);

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())
        ->assertActionNotMounted()
        ->assertHasNoErrors();

    $this->assertModelMissing($session);

    if ($action === 'end') {
        $this->assertModelExists($other);
    } else {
        $this->assertModelMissing($other);
    }

    $this->assertModelExists($this->current);
})->with(['end', 'endAll']);

test('an action after a confirmation outside the app is refused when the permission is gone', function (string $action): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $testAction = $action === 'end' ? TestAction::make('end')->table($session) : TestAction::make('endAll')->table();
    leaveSessionTableForConfirmation($this->subject, $testAction);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $returned = sessionTable($this->subject);

    revokePermissions($this->actor, 'internal.controls.users.update-sessions');

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertForbidden();

    $this->assertModelExists($session);
})->with(['end', 'endAll']);

test('end after a confirmation outside the app does nothing when the session is gone', function (): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $other = UserSession::factory()->forUser($this->subject)->create();
    leaveSessionTableForConfirmation($this->subject, TestAction::make('end')->table($session));
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $returned = sessionTable($this->subject);

    $session->delete();

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertActionNotMounted();

    $this->assertModelExists($other);
});

test('end all kept on the page of one user does not run on the page of another user and is dropped there', function (): void {
    $session = UserSession::factory()->forUser($this->subject)->create();
    $other = User::factory()->create();
    $otherSession = UserSession::factory()->forUser($other)->create();
    $page = leaveSessionTableForConfirmation($this->subject, TestAction::make('endAll')->table());
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    SsoConfirmationMethod::returnTo('internal/controls/users/'.$other->id);
    $elsewhere = sessionTable($other)->assertNoJs();

    $elsewhere->call('resumeConfirmedAction', $elsewhere->instance()->getId());

    SsoConfirmationMethod::returnTo($page);
    sessionTable($this->subject)->assertNoJs();

    $this->assertModelExists($otherSession);
    $this->assertModelExists($session);
});
