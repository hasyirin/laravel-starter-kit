<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
});

function confirmIdentityTwoFactorUser(): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt(resolve(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

test('the icon beside the label switches between the password and the two-factor code and moves the focus into the shown field', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(confirmIdentityTwoFactorUser());

    $page = visit(route('password.confirm', absolute: false));

    $result = $page->script(browserScript(<<<'SCRIPT'
        const visible = (selector) => document.querySelector(selector)?.checkVisibility() === true;
        const password = 'input[name="password"]';
        const code = '[x-ref="code"] input';

        if (! await until(() => visible(password) && ! visible(code))) {
            return 'the password is not the only field at the start';
        }

        document.querySelector('[data-test="use-two-factor-button"]').click();

        if (! await until(() => visible(code) && ! visible(password) && document.activeElement === document.querySelector(code))) {
            return 'the code field is not shown and focused';
        }

        document.querySelector('[data-test="use-password-button"]').click();

        if (! await until(() => visible(password) && ! visible(code) && document.activeElement === document.querySelector(password))) {
            return 'the password is not shown and focused again';
        }

        return 'switched';
        SCRIPT));

    expect($result)->toBe('switched');

    $page->assertNoJavaScriptErrors();
});

test('a wrong two-factor code keeps the code field shown with its error', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(confirmIdentityTwoFactorUser());

    $page = visit(route('password.confirm', absolute: false));

    $result = $page->script(browserScript(<<<'SCRIPT'
        const visible = (selector) => document.querySelector(selector)?.checkVisibility() === true;

        if (! await until(() => visible('[data-test="use-two-factor-button"]'))) {
            return 'no switch';
        }

        document.querySelector('[data-test="use-two-factor-button"]').click();

        if (! await until(() => visible('[data-test="confirm-code-button"]'))) {
            return 'the code field is not shown';
        }

        await wire(document.querySelector('[data-test="confirm-code-button"]')).$set('code', '000000');
        document.querySelector('[data-test="confirm-code-button"]').click();

        if (! await until(() => document.querySelector('[x-ref="code"] [data-flux-error]')?.innerText.trim() !== '' && visible('[x-ref="code"] [data-flux-error]'))) {
            return 'no visible code error';
        }

        await tick();

        return visible('[data-test="confirm-code-button"]') && ! visible('input[name="password"]') ? 'code kept' : 'the password came back';
        SCRIPT));

    expect($result)->toBe('code kept');

    $page->assertNoJavaScriptErrors();
});

test('the identity dialog starts on the password again after it closes on the code field', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(confirmIdentityTwoFactorUser());

    $page = visit(route('settings', ['tab' => 'account'], absolute: false));

    $page->click('[wire\:click="show"]');

    expect($page->script(browserScript("return await until(() => document.querySelector('form[wire\\\\:submit=\"delete\"]')?.checkVisibility() === true);")))->toBeTrue();

    $page->click('form[wire\:submit="delete"] [type="submit"]');

    $result = $page->script(browserScript(<<<'SCRIPT'
        const modal = '[wire\\:name="auth.identity-confirmation-modal"]';
        const visible = (selector) => document.querySelector(`${modal} ${selector}`)?.checkVisibility() === true;

        if (! await until(() => visible('input[name="password"]'))) {
            return 'the dialog shows no password';
        }

        document.querySelector(`${modal} [data-test="use-two-factor-button"]`).click();

        if (! await until(() => visible('[data-test="confirm-code-button"]'))) {
            return 'the code field is not shown';
        }

        return 'code shown';
        SCRIPT));

    expect($result)->toBe('code shown');

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [x-ref="code"] [data-flux-otp-input][tabindex="0"]', 'Escape');

    $result = $page->script(browserScript(<<<'SCRIPT'
        const modal = '[wire\\:name="auth.identity-confirmation-modal"]';
        const visible = (selector) => document.querySelector(`${modal} ${selector}`)?.checkVisibility() === true;

        if (! await until(() => document.querySelector(`${modal} dialog`)?.open !== true)) {
            return 'the dialog did not close';
        }

        await new Promise((resolve) => setTimeout(resolve, 300));
        document.querySelector('form[wire\\:submit="delete"] [type="submit"]').click();

        if (! await until(() => document.querySelector(`${modal} dialog`)?.open === true && visible('input[name="password"]') && ! visible('[data-test="confirm-code-button"]'))) {
            return 'the dialog did not start on the password';
        }

        return 'password first';
        SCRIPT));

    expect($result)->toBe('password first');

    $page->assertNoJavaScriptErrors();
});
