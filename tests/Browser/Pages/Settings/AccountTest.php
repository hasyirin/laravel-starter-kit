<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Models\User;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.password_unless', []);
});

/**
 * Stores a passkey for the user and returns a script that makes the browser sign with its private key, in place of a real device.
 */
function deviceForBrowserPasskey(User $user): string
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    throw_unless($key instanceof OpenSSLAsymmetricKey, RuntimeException::class, 'The test key could not be made.');
    $ec = openssl_pkey_get_details($key)['ec'];
    [$x, $y, $d] = collect([$ec['x'], $ec['y'], $ec['d']])->map(fn (string $part): string => str_pad($part, 32, "\0", STR_PAD_LEFT))->all();

    $record = CredentialRecord::create(
        publicKeyCredentialId: 'browser-credential',
        type: 'public-key',
        transports: [],
        attestationType: 'none',
        trustPath: EmptyTrustPath::create(),
        aaguid: Uuid::fromString('00000000-0000-0000-0000-000000000000'),
        credentialPublicKey: "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20".$x."\x22\x58\x20".$y,
        userHandle: 'user-handle',
        counter: 0,
    );

    $user->passkeys()->create([
        'name' => 'Work laptop',
        'credential_id' => Base64UrlSafe::encodeUnpadded('browser-credential'),
        'credential' => json_decode(WebAuthn::toJson($record), true, flags: JSON_THROW_ON_ERROR),
    ]);

    $device = json_encode([
        'jwk' => ['kty' => 'EC', 'crv' => 'P-256', 'x' => Base64UrlSafe::encodeUnpadded($x), 'y' => Base64UrlSafe::encodeUnpadded($y), 'd' => Base64UrlSafe::encodeUnpadded($d)],
        'origin' => Passkeys::allowedOrigins()[0],
        'rpIdHash' => array_values(unpack('C*', hash('sha256', Passkeys::relyingPartyId(), true))),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    return <<<SCRIPT
        const device = {$device};
        const bytes = (text) => new TextEncoder().encode(text);
        const base64Url = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
        const derInteger = (part) => {
            let start = 0;
            while (start < part.length - 1 && part[start] === 0) start++;
            const value = [...part.slice(start)];

            return value[0] & 0x80 ? [0x02, value.length + 1, 0, ...value] : [0x02, value.length, ...value];
        };
        const privateKey = await crypto.subtle.importKey('jwk', device.jwk, { name: 'ECDSA', namedCurve: 'P-256' }, false, ['sign']);
        navigator.credentials.get = async ({ publicKey }) => {
            const clientDataJSON = bytes(JSON.stringify({ type: 'webauthn.get', challenge: base64Url(publicKey.challenge), origin: device.origin, crossOrigin: false }));
            const authenticatorData = new Uint8Array([...device.rpIdHash, 0x05, 0, 0, 0, 1]);
            const clientDataHash = new Uint8Array(await crypto.subtle.digest('SHA-256', clientDataJSON));
            const raw = new Uint8Array(await crypto.subtle.sign({ name: 'ECDSA', hash: 'SHA-256' }, privateKey, new Uint8Array([...authenticatorData, ...clientDataHash])));
            const r = derInteger(raw.slice(0, 32));
            const s = derInteger(raw.slice(32));

            return {
                id: base64Url(bytes('browser-credential')),
                rawId: bytes('browser-credential').buffer,
                type: 'public-key',
                authenticatorAttachment: 'platform',
                getClientExtensionResults: () => ({}),
                response: {
                    clientDataJSON: clientDataJSON.buffer,
                    authenticatorData: authenticatorData.buffer,
                    signature: new Uint8Array([0x30, r.length + s.length, ...r, ...s]).buffer,
                    userHandle: bytes('user-handle').buffer,
                },
            };
        };
        SCRIPT;
}

test('Delete account opens its dialog, the identity dialog opens with the focus in the password field, and a confirmation by password there deletes the account and signs the user out', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $page = visit(route('settings', ['tab' => 'account'], absolute: false));

    $page->click('[wire\:click="show"]');

    expect($page->script(browserScript("return await until(() => document.querySelector('form[wire\\\\:submit=\"delete\"]')?.checkVisibility() === true);")))->toBeTrue();

    $page->click('form[wire\:submit="delete"] [type="submit"]');

    expect($page->script(browserScript("return await until(() => document.activeElement === document.querySelector('[wire\\\\:name=\"auth.identity-confirmation-modal\"] [name=\"password\"]'));")))->toBeTrue();

    $page->type('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'password')
        ->click('[wire\:name="auth.identity-confirmation-modal"] [data-test="confirm-password-button"]');

    expect($page->script(browserScript("return await until(() => location.pathname === '/');")))->toBeTrue();

    $page->assertSee('Log in')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()?->trashed())->toBeTrue();
});

test('a confirmation by passkey in the identity dialog deletes the account with no second click', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = User::factory()->create();
    $device = deviceForBrowserPasskey($user);
    $this->actingAs($user);

    $page = visit(route('settings', ['tab' => 'account'], absolute: false));

    $page->click('[wire\:click="show"]');

    expect($page->script(browserScript("return await until(() => document.querySelector('form[wire\\\\:submit=\"delete\"]')?.checkVisibility() === true);")))->toBeTrue();

    $page->click('form[wire\:submit="delete"] [type="submit"]');

    $result = $page->script(browserScript(<<<SCRIPT
        {$device}
        const passkeyButton = () => [...document.querySelectorAll('[wire\\\\:name="auth.identity-confirmation-modal"] button')]
            .find((button) => button.innerText.trim() === 'Confirm with passkey' && button.checkVisibility());

        if (! await until(passkeyButton)) {
            return 'no passkey button in the identity dialog';
        }

        passkeyButton().click();

        return await until(() => location.pathname === '/') ? 'signed out' : 'the account was not deleted';
        SCRIPT));

    expect($result)->toBe('signed out');

    $page->assertSee('Log in')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()?->trashed())->toBeTrue();
});

test('Tab stays in the identity dialog over the Delete account dialog, and Esc closes only the identity dialog', function (): void {
    $this->actingAs(User::factory()->create());

    $page = visit(route('settings', ['tab' => 'account'], absolute: false));

    $page->click('[wire\:click="show"]');

    expect($page->script(browserScript("return await until(() => document.querySelector('form[wire\\\\:submit=\"delete\"]')?.checkVisibility() === true);")))->toBeTrue();

    $page->click('form[wire\:submit="delete"] [type="submit"]');

    expect($page->script(browserScript("return await until(() => document.activeElement === document.querySelector('[wire\\\\:name=\"auth.identity-confirmation-modal\"] [name=\"password\"]'));")))->toBeTrue();

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'Tab');

    expect($page->script(<<<'SCRIPT'
        () => {
            const dialog = document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog');

            return dialog.contains(document.activeElement) && document.activeElement !== dialog.querySelector('[name="password"]');
        }
        SCRIPT))->toBeTrue();

    $page->keys('[wire\:name="auth.identity-confirmation-modal"] [name="password"]', 'Escape');

    expect($page->script(browserScript(<<<'SCRIPT'
        const closed = await until(() => document.querySelector('[wire\\:name="auth.identity-confirmation-modal"] dialog')?.open !== true);
        await new Promise((resolve) => setTimeout(resolve, 300));

        return closed && document.querySelector('form[wire\\:submit="delete"]')?.checkVisibility() === true;
        SCRIPT)))->toBeTrue();

    $page->assertNoJavaScriptErrors();
});
