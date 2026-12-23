<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;

test('a passkey check on the login page sends the login routes and navigates to the redirect URL', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);

    $page = visit(route('login', absolute: false));

    $label = json_encode(__('user/passkeys.verify.button'));

    $result = $page->script(browserScript(<<<SCRIPT
        const button = () => [...document.querySelectorAll('button')].find((element) => element.getAttribute('aria-label') === {$label});

        if (! await until(() => window.Passkeys && button())) {
            return 'no passkey button';
        }

        window.Passkeys.verify = async ({ routes }) => {
            window.passkeyRoutes = routes;

            return { redirect: '/after-passkey' };
        };
        Object.defineProperty(window.Livewire, 'navigate', {
            value: (url) => {
                window.navigatedTo = url;
            },
        });
        button().click();

        if (! await until(() => window.navigatedTo !== undefined)) {
            return 'no navigation';
        }

        return { routes: window.passkeyRoutes, navigatedTo: window.navigatedTo };
        SCRIPT));

    expect($result)->toBe([
        'routes' => [
            'options' => route('passkey.login-options'),
            'submit' => route('passkey.login'),
        ],
        'navigatedTo' => '/after-passkey',
    ]);

    $page->assertNoJavaScriptErrors();
});
