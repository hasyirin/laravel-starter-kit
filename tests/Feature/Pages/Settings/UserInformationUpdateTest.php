<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\VerifyEmail;
use App\Domain\User\Rules\PhoneNumber;
use App\Livewire\Settings\UserInformation;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('the user information page is displayed', function (): void {
    $this->actingAs($user = User::factory()->create());

    $this->get('/settings')->assertOk();
});

test('user information can be updated', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(UserInformation::class)
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->call('save');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when email address is unchanged', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(UserInformation::class)
        ->set('name', 'Test User')
        ->set('email', $user->email)
        ->call('save');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('the email is stored in lowercase', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(UserInformation::class)
        ->set('email', 'Alice@Example.COM')
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'alice@example.com')->exists())->toBeTrue()
        ->and(User::factory()->create(['email' => 'Bob@Example.COM'])->email)->toBe('bob@example.com');
});

test('an email that differs from another user only in case is taken', function (): void {
    User::factory()->create(['email' => 'bob@example.com']);
    $this->actingAs(User::factory()->create());

    Livewire::test(UserInformation::class)
        ->set('email', 'Bob@Example.com')
        ->call('save')
        ->assertHasErrors(['email' => 'unique']);
});

test('the verification email can be sent six times a minute', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    Notification::fake();
    $this->actingAs($user = User::factory()->unverified()->create());

    $component = Livewire::test(UserInformation::class);

    foreach (range(1, 7) as $attempt) {
        $component->call('resendVerificationNotification');
    }

    Notification::assertSentToTimes($user, VerifyEmail::class, 6);
    $component->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Too many verification emails.'));
});

test('the phone number can be changed, and the change unverifies it', function (): void {
    $this->actingAs($user = User::factory()->create());

    Livewire::test(UserInformation::class)->set('phone', '+60198765432')->call('save')->assertHasNoErrors();

    expect($user->refresh()->phone)->toBe('+60198765432')
        ->and($user->phone_verified_at)->toBeNull();
});

test('saving the same phone number keeps it verified', function (): void {
    $this->actingAs($user = User::factory()->create());

    Livewire::test(UserInformation::class)->set('name', 'Test User')->call('save')->assertHasNoErrors();

    expect($user->refresh()->phone_verified_at)->not->toBeNull();
});

test('the phone number is required', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(UserInformation::class)->set('phone', '')->call('save')->assertHasErrors(['phone' => 'required']);
});

test('a holder of bypass-authorization may remove the phone number', function (): void {
    $this->seed(PermissionSeeder::class);
    $this->actingAs($user = User::factory()->create());
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));

    Livewire::test(UserInformation::class)->set('phone', '')->call('save')->assertHasNoErrors();

    expect($user->refresh()->phone)->toBeNull()
        ->and($user->phone_verified_at)->toBeNull();
});

test('a phone number in local format is refused', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(UserInformation::class)->set('phone', '0123456789')->call('save')->assertHasErrors(['phone' => PhoneNumber::class]);
});

test('a phone number that another user has is taken', function (): void {
    User::factory()->create(['phone' => '+60198765432']);
    $this->actingAs(User::factory()->create());

    Livewire::test(UserInformation::class)->set('phone', '+60198765432')->call('save')->assertHasErrors(['phone' => 'unique']);
});

test('an unverified phone number links to the phone verification page', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);

    $this->actingAs(User::factory()->unverifiedPhone()->create());

    Livewire::test(UserInformation::class)
        ->assertSee(__('user/settings.user_information.phone_unverified'))
        ->assertSee(route('phone-verification.notice'));
});

test('an unverified phone number shows no notice when phone verification is off', function (): void {
    $this->disableFeature(Feature::PhoneVerification, Feature::SmsPasswordReset);
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    Livewire::test(UserInformation::class)->assertDontSee(__('user/settings.user_information.phone_unverified'));
});

test('an unverified email shows no notice when email verification is off', function (): void {
    $this->disableFeature(Feature::EmailVerification);
    $this->actingAs(User::factory()->unverified()->create());

    Livewire::test(UserInformation::class)->assertDontSee(__('user/settings.user_information.unverified'));
});

test('resending the verification email sends nothing when email verification is off', function (): void {
    $this->disableFeature(Feature::EmailVerification);
    Notification::fake();
    $this->actingAs($user = User::factory()->unverified()->create());

    Livewire::test(UserInformation::class)->call('resendVerificationNotification');

    Notification::assertNothingSentTo($user);
});

test('changing the email sends one verification link to the new address and says so', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
    $links = collect();
    Event::listen(NotificationSending::class, function (NotificationSending $event) use ($links): void {
        if ($event->notification instanceof VerifyEmail) {
            $links->push(['to' => $event->notifiable->routeNotificationFor('mail', $event->notification), 'stored' => User::query()->whereKey($event->notifiable->getKey())->value('email')]);
        }
    });
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(UserInformation::class)
        ->set('email', 'new@example.com')
        ->call('save')
        ->assertHasNoErrors();

    expect($links->all())->toBe([['to' => 'new@example.com', 'stored' => 'new@example.com']]);
    $component->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/settings.user_information.updated'))
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/settings.user_information.verification_sent'));
});

test('saving the same email sends no verification link', function (string $email): void {
    Notification::fake();
    $this->actingAs($user = User::factory()->create(['email' => 'alice@example.com']));

    $component = Livewire::test(UserInformation::class)
        ->set('email', $email)
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertNotSentTo($user, VerifyEmail::class);
    $component->assertNotDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/settings.user_information.verification_sent'));
})->with([
    'the same email' => 'alice@example.com',
    'a change of case only' => 'Alice@Example.COM',
]);

test('changing the email sends no verification link when email verification is off', function (): void {
    $this->disableFeature(Feature::EmailVerification);
    Notification::fake();
    $this->actingAs($user = User::factory()->create());

    Livewire::test(UserInformation::class)
        ->set('email', 'new@example.com')
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertNotSentTo($user, VerifyEmail::class);
});

test('at the limit, changing the email stores it and sends no link', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
    Notification::fake();
    $this->actingAs($user = User::factory()->unverified()->create());
    $component = Livewire::test(UserInformation::class);
    foreach (range(1, 6) as $attempt) {
        $component->call('resendVerificationNotification');
    }

    $component->set('email', 'new@example.com')->call('save')->assertHasNoErrors();

    expect($user->fresh()->email)->toBe('new@example.com');
    Notification::assertSentToTimes($user, VerifyEmail::class, 6);
    $component->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/settings.user_information.updated'))
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Too many verification emails.'));
});

test('each email change counts toward the limit of the verification link', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
    Notification::fake();
    $this->actingAs($user = User::factory()->create());
    $component = Livewire::test(UserInformation::class);

    foreach (range(1, 6) as $change) {
        $component->set('email', "change{$change}@example.com")->call('save')->assertHasNoErrors();
    }

    Notification::assertSentToTimes($user, VerifyEmail::class, 6);

    $component->set('email', 'change7@example.com')->call('save')->assertHasNoErrors();

    expect($user->fresh()->email)->toBe('change7@example.com');
    Notification::assertSentToTimes($user, VerifyEmail::class, 6);
    $component->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Too many verification emails.'));
});
