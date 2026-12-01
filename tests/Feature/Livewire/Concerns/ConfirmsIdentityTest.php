<?php

declare(strict_types=1);

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\Settings\DeleteUserForm;
use Illuminate\Http\Request;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;
use Tests\Fixtures\Livewire\ConfirmsIdentityHost;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    SsoConfirmationMethod::registerRoute();

    $this->actingAs(User::factory()->create());
});

function confirmIdentityOn(Testable $component): Testable
{
    return $component->dispatch(IdentityConfirmationForm::event(), host: $component->instance()->getId());
}

function redirectForConfirmationOn(Testable $component, string $method = 'sso'): Testable
{
    return $component->dispatch(IdentityConfirmationForm::redirectEvent(), host: $component->instance()->getId(), method: $method);
}

function leaveForConfirmation(string $action = 'runSsoAction', array $parameters = []): Testable
{
    $component = Livewire::test(ConfirmsIdentityHost::class, $parameters)->set('note', 'kept')->call($action);

    redirectForConfirmationOn($component)->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($component->snapshot['memo']['path']);

    return $component;
}

function resumeExpression(Testable $component): string
{
    return sprintf("\$wire.resumeConfirmedAction('%s')", $component->instance()->getId());
}

function resumeAfterReturn(Testable $component): Testable
{
    return $component->call('resumeConfirmedAction', $component->instance()->getId());
}

test('an action that needs a confirmation runs after a confirmation by any method', function (IsConfirmationMethod $method): void {
    IdentityConfirmation::record($method);

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runPlainAction')
        ->assertNoRedirect()
        ->assertNotDispatched('show')
        ->assertSet('plainActionRuns', 1);
})->with([
    'password' => [ConfirmationMethod::Password],
    'passkey' => [ConfirmationMethod::Passkey],
    'sso' => [SsoConfirmationMethod::Sso],
]);

test('an action that needs a confirmation runs after a confirmation that Laravel wrote without a method', function (): void {
    session()->put('auth.password_confirmed_at', now()->unix());

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runPlainAction')
        ->assertNoRedirect()
        ->assertSet('plainActionRuns', 1);
});

test('an action that needs a confirmation by one method runs after a confirmation by that method', function (): void {
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runSsoAction')
        ->assertNoRedirect()
        ->assertSet('ssoActionRuns', 1);
});

test('an action without a fresh confirmation opens the identity confirmation dialog and does nothing else', function (): void {
    $component = Livewire::test(ConfirmsIdentityHost::class);

    $component->call('runPlainAction')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $component->instance()->getId(), method: null)
        ->assertNoRedirect()
        ->assertSet('plainActionRuns', 0)
        ->assertSet('actionAwaitingConfirmation', 'runPlainAction');

    expect(session()->has('url.intended'))->toBeFalse();
});

test('an action that needs a confirmation by one method opens the dialog with that method for a user confirmed by another method', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);
    $component = Livewire::test(ConfirmsIdentityHost::class);

    $component->call('runSsoAction')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $component->instance()->getId(), method: 'sso')
        ->assertNoRedirect()
        ->assertSet('ssoActionRuns', 0)
        ->assertSet('methodAwaitingConfirmation', 'sso');
});

test('an action with an expired confirmation opens the dialog again', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runPlainAction')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show')
        ->assertNoRedirect()
        ->assertSet('plainActionRuns', 0);
});

test('the waiting action runs once after the confirmation of its host with no second call', function (): void {
    $component = Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    confirmIdentityOn($component)
        ->assertSet('plainActionRuns', 1)
        ->assertSet('actionAwaitingConfirmation', null)
        ->assertSet('methodAwaitingConfirmation', null)
        ->assertNotDispatched('show');

    confirmIdentityOn($component)->assertSet('plainActionRuns', 1);
});

test('a confirmation of another host runs nothing and keeps the waiting action', function (): void {
    $component = Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $component->dispatch(IdentityConfirmationForm::event(), host: 'other-component-id')
        ->assertSet('plainActionRuns', 0)
        ->assertSet('actionAwaitingConfirmation', 'runPlainAction');
});

test('only the host renders again on a confirmation', function (): void {
    $host = Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction');
    $other = Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction');
    $idle = Livewire::test(ConfirmsIdentityHost::class);

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $other->dispatch(IdentityConfirmationForm::event(), host: $host->instance()->getId());
    $idle->dispatch(IdentityConfirmationForm::event(), host: $host->instance()->getId());
    confirmIdentityOn($host);

    expect($other->effects)->not->toHaveKey('html')
        ->and($idle->effects)->not->toHaveKey('html')
        ->and($host->effects)->toHaveKey('html');
});

test('a confirmation without a waiting action runs nothing', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    confirmIdentityOn(Livewire::test(ConfirmsIdentityHost::class))
        ->assertSet('plainActionRuns', 0)
        ->assertSet('ssoActionRuns', 0);
});

test('a confirmation event that the browser sends without a confirmation runs nothing and opens the dialog again', function (): void {
    $component = Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction');

    confirmIdentityOn($component)
        ->assertSet('plainActionRuns', 0)
        ->assertSet('actionAwaitingConfirmation', 'runPlainAction')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $component->instance()->getId());
});

test('a confirmation by another method runs nothing for an action that needs one method', function (): void {
    $component = Livewire::test(ConfirmsIdentityHost::class)->call('runSsoAction');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    confirmIdentityOn($component)
        ->assertSet('ssoActionRuns', 0)
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', method: 'sso');
});

test('the browser cannot change the waiting action or its method', function (string $property): void {
    expect(fn () => Livewire::test(ConfirmsIdentityHost::class)->set($property, 'runSsoAction'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['actionAwaitingConfirmation', 'methodAwaitingConfirmation']);

test('a component that needs a confirmation by one method on mount sends a user confirmed by another method to confirm by that method', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    Livewire::test(ConfirmsIdentityHost::class, ['needsSsoOnMount' => true])
        ->assertStatus(302)
        ->assertHeader('Location', route('password.confirm', ['method' => 'sso']));

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
});

test('a method outside the app keeps the waiting action, sets the intended page to the page of the host, and sends the person to the method', function (): void {
    session()->put('url.intended', route('settings', ['tab' => 'security']));
    $component = Livewire::test(ConfirmsIdentityHost::class)->call('runSsoAction');

    redirectForConfirmationOn($component)
        ->assertRedirect(route('sso.confirm'))
        ->assertSet('ssoActionRuns', 0);

    expect(session('url.intended'))->toBe(url($component->snapshot['memo']['path']));
});

test('the redirect event does nothing for another host, without a waiting action, or for a method that the waiting action cannot use', function (Testable $component): void {
    session()->put('url.intended', route('settings', ['tab' => 'security']));

    $component->assertNoRedirect();

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    Livewire::test(ConfirmsIdentityHost::class)->assertNoJs();

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
})->with([
    'another host' => fn (): Testable => Livewire::test(ConfirmsIdentityHost::class)->call('runSsoAction')->dispatch(IdentityConfirmationForm::redirectEvent(), host: 'other-component-id', method: 'sso'),
    'no waiting action' => fn (): Testable => redirectForConfirmationOn(Livewire::test(ConfirmsIdentityHost::class)),
    'a method that confirms on the page' => fn (): Testable => redirectForConfirmationOn(Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction'), 'password'),
    'an unknown method' => fn (): Testable => redirectForConfirmationOn(Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction'), 'retired'),
    'a method that the person cannot use' => fn (): Testable => redirectForConfirmationOn(Livewire::test(ConfirmsIdentityHost::class)->call('runPlainAction'), 'passkey'),
    'a method that the waiting action does not accept' => fn (): Testable => redirectForConfirmationOn(Livewire::test(ConfirmsIdentityHost::class)->call('runPasswordAction')),
]);

test('after a confirmation outside the app the waiting action runs with its state in a Livewire request after the mount, not in the mount', function (): void {
    leaveForConfirmation();

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $component = Livewire::test(ConfirmsIdentityHost::class)
        ->assertSet('ssoActionRuns', 0)
        ->assertSet('note', '');

    $component->assertJs(resumeExpression($component));

    resumeAfterReturn($component)
        ->assertSet('ssoActionRuns', 1)
        ->assertSet('note', 'kept')
        ->assertSet('actionAwaitingConfirmation', null)
        ->assertSet('stateAwaitingConfirmation', null)
        ->assertNotDispatched('show');
});

test('after the identity provider refuses, a confirmation by another accepted method lets the waiting action continue', function (): void {
    leaveForConfirmation('runPlainAction');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $component = Livewire::test(ConfirmsIdentityHost::class);

    resumeAfterReturn($component->assertJs(resumeExpression($component)))->assertSet('plainActionRuns', 1);
});

test('the waiting action after a method outside the app runs once', function (): void {
    leaveForConfirmation();
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $component = Livewire::test(ConfirmsIdentityHost::class);
    resumeAfterReturn($component)->assertSet('ssoActionRuns', 1);

    resumeAfterReturn($component)->assertSet('ssoActionRuns', 1);
    Livewire::test(ConfirmsIdentityHost::class)->assertNoJs()->assertSet('actionAwaitingConfirmation', null);
});

test('the waiting action does not continue after a method outside the app', function (Closure $between): void {
    leaveForConfirmation();

    $between();

    Livewire::test(ConfirmsIdentityHost::class)
        ->assertNoJs()
        ->assertSet('actionAwaitingConfirmation', null)
        ->assertSet('ssoActionRuns', 0);
})->with([
    'after more than 10 minutes' => [function (): void {
        test()->travel(601)->seconds();
        IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    }],
    'without a confirmation newer than the waiting action' => [function (): void {}],
    'with a confirmation by another method than the one it needs' => [fn () => IdentityConfirmation::record(ConfirmationMethod::Password)],
    'after the tab gate asks' => [function (): void {
        Livewire::test(ConfirmsIdentityHost::class, ['needsSsoOnMount' => true])->assertStatus(302);
        IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    }],
]);

test('the waiting action continues within 10 minutes', function (): void {
    leaveForConfirmation();
    test()->travel(600)->seconds();
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $component = Livewire::test(ConfirmsIdentityHost::class);

    resumeAfterReturn($component->assertJs(resumeExpression($component)))->assertSet('ssoActionRuns', 1);
});

test('another component class leaves the waiting action for its own class', function (): void {
    leaveForConfirmation();
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    Livewire::test(DeleteUserForm::class)->assertNoJs();

    $component = Livewire::test(ConfirmsIdentityHost::class);

    resumeAfterReturn($component->assertJs(resumeExpression($component)))->assertSet('ssoActionRuns', 1);
});

test('a host that keeps no state goes to the method and does not continue after it', function (): void {
    leaveForConfirmation(parameters: ['continuesAfterRedirect' => false]);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    Livewire::test(ConfirmsIdentityHost::class, ['continuesAfterRedirect' => false])
        ->assertNoJs()
        ->assertSet('ssoActionRuns', 0);
});

test('the waiting action checks the confirmation again when it continues', function (): void {
    leaveForConfirmation();
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $component = Livewire::test(ConfirmsIdentityHost::class);

    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    resumeAfterReturn($component)
        ->assertSet('ssoActionRuns', 0)
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $component->instance()->getId(), method: 'sso');
});

test('the browser cannot change the state of the waiting action', function (): void {
    expect(fn () => Livewire::test(ConfirmsIdentityHost::class)->set('stateAwaitingConfirmation', ['note' => 'changed']))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('a waiting action kept on one page does not run on another page and is dropped there', function (): void {
    $component = leaveForConfirmation();
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    SsoConfirmationMethod::returnTo('another-page');
    Livewire::test(ConfirmsIdentityHost::class)->assertNoJs()->assertSet('actionAwaitingConfirmation', null);

    SsoConfirmationMethod::returnTo($component->snapshot['memo']['path']);
    Livewire::test(ConfirmsIdentityHost::class)->assertNoJs()->assertSet('ssoActionRuns', 0);
});

test('a new ask on a component that was already on the page forgets the action that waits for a method outside the app', function (): void {
    $early = Livewire::test(ConfirmsIdentityHost::class);
    leaveForConfirmation();

    $early->call('runPlainAction')->assertSet('plainActionRuns', 0);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    Livewire::test(ConfirmsIdentityHost::class)->assertNoJs()->assertSet('ssoActionRuns', 0);
});

test('an action that runs with a confirmation on a component that was already on the page forgets the action that waits for a method outside the app', function (): void {
    $early = Livewire::test(ConfirmsIdentityHost::class);
    leaveForConfirmation();
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $early->call('runPlainAction')->assertSet('plainActionRuns', 1);

    Livewire::test(ConfirmsIdentityHost::class)->assertNoJs()->assertSet('ssoActionRuns', 0);
});

test('the intended page is the page of the host with the query of the page from the Referer', function (?string $referer, string $intended): void {
    $component = Livewire::test(ConfirmsIdentityHost::class)->call('runSsoAction');
    $headers = ['HTTP_X_LIVEWIRE' => 'true', ...($referer === null ? [] : ['HTTP_REFERER' => url($referer)])];
    app()->instance('request', Request::create('/livewire/update', 'POST', ['components' => [['snapshot' => json_encode(['memo' => ['path' => 'settings']])]]], server: $headers));

    $component->instance()->redirectForConfirmation($component->instance()->getId(), 'sso');

    expect(session('url.intended'))->toBe(url($intended));
})->with([
    'a Referer with a tab' => ['/settings?tab=security', 'settings?tab=security'],
    'no Referer' => [null, 'settings'],
]);
