<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserSession;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.password_unless', []);
});

test('End session in the Sessions tab opens its dialog, and a confirmation by password in the identity dialog ends the session with no second click', function (): void {
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-sessions');
    $subject = User::factory()->create();
    $session = UserSession::factory()->forUser($subject)->create();
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.show', ['user' => $subject, 'tab' => 'sessions'], absolute: false));

    $page->assertVisible('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $page->click('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $result = $page->script(browserScript(<<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'End session' && item.checkVisibility());
        const submit = () => [...document.querySelectorAll('.fi-modal-footer-actions button')].find((button) => button.innerText.trim() === 'End session' && button.checkVisibility());

        if (! await until(item)) {
            return 'no End session item';
        }

        item().click();

        if (! await until(submit)) {
            return 'the end dialog did not open';
        }

        submit().click();

        return await until(() => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] [name="password"]')?.checkVisibility() === true) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    $page->type('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'password')
        ->click('[wire\:name="auth.identity-confirmation-modal"] [data-test="confirm-password-button"]');

    expect($page->script(browserScript(<<<'SCRIPT'
        return await until(() => document.body.innerText.includes('The session is ended.')
            && ! [...document.querySelectorAll('.fi-modal-footer-actions button')].some((button) => button.checkVisibility()));
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();

    $this->assertModelMissing($session);
});

test('the identity dialog over the End session dialog takes the focus, Esc closes only the identity dialog, and End session then asks again and ends the session after the confirmation', function (): void {
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-sessions');
    $subject = User::factory()->create();
    $session = UserSession::factory()->forUser($subject)->create();
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.show', ['user' => $subject, 'tab' => 'sessions'], absolute: false));

    $page->assertVisible('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $page->click('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $helpers = <<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'End session' && item.checkVisibility());
        const submit = () => [...document.querySelectorAll('.fi-modal-footer-actions button')].find((button) => button.innerText.trim() === 'End session' && button.checkVisibility());
        const identityDialog = () => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog');
        const password = () => identityDialog()?.querySelector('[name="password"]');
        const asked = () => identityDialog()?.open === true && password()?.checkVisibility() === true;
        SCRIPT;

    $result = $page->script(browserScript(<<<SCRIPT
        {$helpers}
        if (! await until(item)) {
            return 'no End session item';
        }

        item().click();

        if (! await until(submit)) {
            return 'the end dialog did not open';
        }

        submit().click();

        return await until(asked) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    expect($page->script(browserScript(<<<SCRIPT
        {$helpers}
        return await until(() => document.activeElement === password());
        SCRIPT)))->toBeTrue();

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'Escape');

    $result = $page->script(browserScript(<<<SCRIPT
        {$helpers}
        if (! await until(() => identityDialog()?.open !== true)) {
            return 'the identity dialog stayed open';
        }

        await new Promise((resolve) => setTimeout(resolve, 300));

        if (! submit()) {
            return 'the end dialog closed';
        }

        submit().click();

        return await until(asked) ? 'asked again' : 'the identity dialog did not open again';
        SCRIPT));

    expect($result)->toBe('asked again');

    $page->type('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'password')
        ->click('[wire\:name="auth.identity-confirmation-modal"] [data-test="confirm-password-button"]');

    expect($page->script(browserScript(<<<'SCRIPT'
        return await until(() => document.body.innerText.includes('The session is ended.')
            && ! [...document.querySelectorAll('.fi-modal-footer-actions button')].some((button) => button.checkVisibility()));
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();

    $this->assertModelMissing($session);
});

test('Tab and Shift+Tab stay in the identity dialog over the End session dialog, and after Esc Tab moves through the End session dialog again', function (): void {
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-sessions');
    $subject = User::factory()->create();
    $session = UserSession::factory()->forUser($subject)->create();
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.show', ['user' => $subject, 'tab' => 'sessions'], absolute: false));

    $page->assertVisible('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $page->click('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $helpers = <<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'End session' && item.checkVisibility());
        const submit = () => [...document.querySelectorAll('.fi-modal-footer-actions button')].find((button) => button.innerText.trim() === 'End session' && button.checkVisibility());
        const identityDialog = () => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog');
        const password = () => identityDialog()?.querySelector('[name="password"]');
        const asked = () => identityDialog()?.open === true && password()?.checkVisibility() === true;
        SCRIPT;

    $result = $page->script(browserScript(<<<SCRIPT
        {$helpers}
        if (! await until(item)) {
            return 'no End session item';
        }

        item().click();

        if (! await until(submit)) {
            return 'the end dialog did not open';
        }

        submit().click();

        return await until(asked) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    expect($page->script(browserScript(<<<SCRIPT
        {$helpers}
        const trapActive = () => {
            const tabbables = [...identityDialog().querySelectorAll('button, input, a[href], [tabindex]:not([tabindex="-1"])')]
                .filter((element) => ! element.disabled && element.checkVisibility());
            const last = tabbables.at(-1);

            last.focus();

            if (document.activeElement !== last) {
                return false;
            }

            last.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }));

            return document.activeElement !== last && identityDialog().contains(document.activeElement);
        };

        if (! await until(trapActive)) {
            return false;
        }

        password().focus();

        return document.activeElement === password();
        SCRIPT)))->toBeTrue();

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'Tab');

    expect($page->script(<<<'SCRIPT'
        () => {
            const dialog = document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog');

            return {
                inside: dialog.contains(document.activeElement),
                moved: document.activeElement !== dialog.querySelector('[name="password"]'),
                focusable: document.activeElement.matches('button, input, a[href], [tabindex]'),
            };
        }
        SCRIPT))->toBe(['inside' => true, 'moved' => true, 'focusable' => true]);

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'Shift+Tab');

    expect($page->script(<<<'SCRIPT'
        () => {
            const dialog = document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog');

            return {
                inside: dialog.contains(document.activeElement),
                moved: document.activeElement !== dialog.querySelector('[name="password"]'),
            };
        }
        SCRIPT))->toBe(['inside' => true, 'moved' => true]);

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'Escape');

    $result = $page->script(browserScript(<<<SCRIPT
        {$helpers}
        if (! await until(() => identityDialog()?.open !== true)) {
            return 'the identity dialog stayed open';
        }

        await new Promise((resolve) => setTimeout(resolve, 300));

        return submit() ? 'closed' : 'the end dialog closed';
        SCRIPT));

    expect($result)->toBe('closed');

    $page->keys('.fi-modal-footer-actions button:has-text("End session"):visible', 'Tab');

    expect($page->script(<<<'SCRIPT'
        () => {
            const modalWindow = [...document.querySelectorAll('.fi-modal-window')].find((candidate) => candidate.checkVisibility());
            const last = [...modalWindow.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')]
                .filter((element) => ! element.disabled && element.tabIndex >= 0 && element.checkVisibility())
                .at(-1);

            return {
                pressedIsLast: last.matches('.fi-modal-footer-actions button') && last.innerText.trim() === 'End session',
                inside: modalWindow.contains(document.activeElement),
                moved: document.activeElement !== last,
            };
        }
        SCRIPT))->toBe(['pressedIsLast' => true, 'inside' => true, 'moved' => true]);

    $this->assertModelExists($session);
});

test('the close button of the identity dialog over the End session dialog closes only the identity dialog, and Tab then moves through the End session dialog again', function (): void {
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-sessions');
    $subject = User::factory()->create();
    $session = UserSession::factory()->forUser($subject)->create();
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.show', ['user' => $subject, 'tab' => 'sessions'], absolute: false));

    $page->assertVisible('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $page->click('.fi-ta-row .fi-ta-actions .fi-dropdown-trigger button');

    $helpers = <<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'End session' && item.checkVisibility());
        const submit = () => [...document.querySelectorAll('.fi-modal-footer-actions button')].find((button) => button.innerText.trim() === 'End session' && button.checkVisibility());
        const identityDialog = () => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog');
        const password = () => identityDialog()?.querySelector('[name="password"]');
        const asked = () => identityDialog()?.open === true && password()?.checkVisibility() === true;
        SCRIPT;

    $result = $page->script(browserScript(<<<SCRIPT
        {$helpers}
        if (! await until(item)) {
            return 'no End session item';
        }

        item().click();

        if (! await until(submit)) {
            return 'the end dialog did not open';
        }

        submit().click();

        return await until(asked) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    $page->click('[wire\:name="auth.identity-confirmation-modal"] dialog button[aria-label="Close modal"]');

    $result = $page->script(browserScript(<<<SCRIPT
        {$helpers}
        if (! await until(() => identityDialog()?.open !== true)) {
            return 'the identity dialog stayed open';
        }

        await new Promise((resolve) => setTimeout(resolve, 300));

        return submit() ? 'closed' : 'the end dialog closed';
        SCRIPT));

    expect($result)->toBe('closed');

    $page->keys('.fi-modal-footer-actions button:has-text("End session"):visible', 'Tab');

    expect($page->script(<<<'SCRIPT'
        () => {
            const modalWindow = [...document.querySelectorAll('.fi-modal-window')].find((candidate) => candidate.checkVisibility());
            const last = [...modalWindow.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')]
                .filter((element) => ! element.disabled && element.tabIndex >= 0 && element.checkVisibility())
                .at(-1);

            return {
                pressedIsLast: last.matches('.fi-modal-footer-actions button') && last.innerText.trim() === 'End session',
                inside: modalWindow.contains(document.activeElement),
                moved: document.activeElement !== last,
            };
        }
        SCRIPT))->toBe(['pressedIsLast' => true, 'inside' => true, 'moved' => true]);

    $page->assertNoJavaScriptErrors();

    $this->assertModelExists($session);
});

test('End session in the deferred Sessions tab continues after a confirmation outside the app and ends the session with no second click', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    SsoConfirmationMethod::registerRoute();
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-sessions');
    $subject = User::factory()->create();
    $session = UserSession::factory()->forUser($subject)->create();
    $other = UserSession::factory()->forUser($subject)->create();
    $actions = '.fi-ta-row:has-text("'.$session->ip_address.'") .fi-ta-actions .fi-dropdown-trigger button';
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.show', ['user' => $subject, 'tab' => 'sessions'], absolute: false));

    $page->assertVisible($actions);

    $page->click($actions);

    $result = $page->script(browserScript(<<<'SCRIPT'
        const item = () => [...document.querySelectorAll('.fi-dropdown-list-item')].find((item) => item.innerText.trim() === 'End session' && item.checkVisibility());
        const submit = () => [...document.querySelectorAll('.fi-modal-footer-actions button')].find((button) => button.innerText.trim() === 'End session' && button.checkVisibility());

        if (! await until(item)) {
            return 'no End session item';
        }

        item().click();

        if (! await until(submit)) {
            return 'the end dialog did not open';
        }

        submit().click();

        return await until(() => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] [data-test="confirm-sso-button"]')?.checkVisibility() === true) ? 'asked' : 'the identity dialog did not open';
        SCRIPT));

    expect($result)->toBe('asked');

    $page->click('[wire\:name="auth.identity-confirmation-modal"] [data-test="confirm-sso-button"]');

    expect($page->script(browserScript(<<<'SCRIPT'
        return await until(() => new URLSearchParams(location.search).get('tab') === 'sessions'
            && document.body?.innerText.includes('The session is ended.') === true);
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();

    expect(UserSession::query()->whereKey($session->id)->exists())->toBeFalse()
        ->and(UserSession::query()->whereKey($other->id)->exists())->toBeTrue();
});

test('on a phone, a long name and email stay inside the page and the header buttons stack below them', function (): void {
    $this->seed(PermissionSeeder::class);
    $actor = User::factory()->create();
    grantPermissions($actor, 'internal.access', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-status', 'internal.controls.users.impersonate');
    $subject = User::factory()->create([
        'name' => 'Muhammad Abdullah Wolfeschlegelsteinhausenbergerdorff bin Abdul Rahman',
        'email' => str_repeat('a', 48).'@example.com',
    ]);
    $this->actingAs($actor);

    $page = visit(route('internal.controls.users.show', $subject, absolute: false))->resize(375, 812);

    expect($page->script(browserScript(<<<'SCRIPT'
        const button = (name) => document.querySelector(`[data-test="${name}-button"]`);
        const heading = () => [...document.querySelectorAll('[data-flux-heading]')].find((element) => element.textContent.includes('Wolfeschlegel'));

        await until(() => innerWidth === 375 && button('deactivate')?.checkVisibility() === true);

        const inside = (element) => element.getBoundingClientRect().left >= 0 && element.getBoundingClientRect().right <= innerWidth;
        const [impersonate, deactivate] = [button('impersonate'), button('deactivate')].map((element) => element.getBoundingClientRect());

        return {
            fits: document.documentElement.scrollWidth <= innerWidth,
            headingInside: inside(heading()),
            subheadingInside: inside(heading().parentElement.nextElementSibling),
            buttonsInside: inside(button('impersonate')) && inside(button('deactivate')),
            belowName: impersonate.top >= heading().getBoundingClientRect().bottom,
            stacked: deactivate.top >= impersonate.bottom && deactivate.width === impersonate.width,
        };
        SCRIPT)))->toBe([
        'fits' => true,
        'headingInside' => true,
        'subheadingInside' => true,
        'buttonsInside' => true,
        'belowName' => true,
        'stacked' => true,
    ]);

    $page->assertNoJavaScriptErrors();
});
