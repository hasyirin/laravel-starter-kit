<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Models\User;
use Pest\Browser\Api\PendingAwaitablePage;

beforeEach(function (): void {
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
});

function visitTwoFactorChallenge(): PendingAwaitablePage
{
    $user = User::factory()->withTwoFactor()->create();

    $page = visit(route('login', absolute: false));

    $page->type('[name="email"]', $user->email)
        ->type('[name="password"]', 'password')
        ->click('[data-test="login-button"]');

    return $page;
}

function twoFactorChallengeScript(string $body): string
{
    $path = json_encode(route('two-factor.login', absolute: false));

    return browserScript(<<<SCRIPT
        const code = () => document.querySelector('[x-ref="code"] input');
        const recovery = () => document.querySelector('input[name="recovery_code"]');
        const challenge = () => Alpine.\$data(document.querySelector('[x-ref="code"]'));
        const switchLink = (text) => [...document.querySelectorAll('span')].find((span) => span.innerText.trim() === text && span.checkVisibility());
        const fill = () => {
            challenge().code = '123';
            challenge().recovery_code = 'abc';

            return challenge().code === '123' && recovery().value === 'abc';
        };
        const empty = () => challenge().code === '' && challenge().recovery_code === '' && recovery().value === '';

        if (! await until(() => location.pathname === {$path} && code()?.checkVisibility())) {
            return 'the challenge did not open';
        }

        {$body}
        SCRIPT);
}

test('the two-factor challenge focuses the code at the start, and each switch shows and focuses the other field and clears both fields', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $page = visitTwoFactorChallenge();

    $useRecoveryCode = json_encode(__('auth/two-factor-challenge.use_recovery_code'));
    $useCode = json_encode(__('auth/two-factor-challenge.use_authentication_code'));

    $result = $page->script(twoFactorChallengeScript(<<<SCRIPT
        if (! await until(() => document.activeElement === code())) {
            return 'the code field is not focused at the start';
        }

        if (! await until(fill)) {
            return 'the fields were not filled before the first switch';
        }

        switchLink({$useRecoveryCode}).click();

        if (! await until(() => recovery().checkVisibility() && ! code().checkVisibility() && empty())) {
            return 'the recovery field is not shown with both fields empty';
        }

        if (! await until(() => document.activeElement === recovery())) {
            return 'the recovery field is not focused';
        }

        if (! await until(fill)) {
            return 'the fields were not filled before the second switch';
        }

        switchLink({$useCode}).click();

        if (! await until(() => code().checkVisibility() && ! recovery().checkVisibility() && empty())) {
            return 'the code field is not shown with both fields empty';
        }

        if (! await until(() => document.activeElement === code())) {
            return 'the code field is not focused';
        }

        return 'switched';
        SCRIPT));

    expect($result)->toBe('switched');

    $page->assertNoJavaScriptErrors();
});

test('a wrong recovery code shows the recovery field again after the reload', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $page = visitTwoFactorChallenge();

    $useRecoveryCode = json_encode(__('auth/two-factor-challenge.use_recovery_code'));

    expect($page->script(twoFactorChallengeScript(<<<SCRIPT
        switchLink({$useRecoveryCode}).click();

        return await until(() => recovery()?.checkVisibility() === true);
        SCRIPT)))->toBeTrue();

    $action = route('two-factor.login.store', absolute: false);

    $page->type('[name="recovery_code"]', 'wrong-code')
        ->click("form[action$=\"{$action}\"] [type=\"submit\"]");

    expect($page->script(browserScript(<<<'SCRIPT'
        const recovery = () => document.querySelector('input[name="recovery_code"]');
        const error = () => recovery()?.closest('[data-flux-field]')?.querySelector('[data-flux-error]');

        return await until(() => error()?.innerText.trim() && recovery().checkVisibility() && ! document.querySelector('[x-ref="code"]').checkVisibility());
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});
