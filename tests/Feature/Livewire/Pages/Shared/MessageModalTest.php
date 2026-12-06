<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Actions\ResendMessage;
use App\Domain\Shared\Message\Enums\MessageFailureReason;
use App\Domain\Shared\Message\Enums\MessageStatus;
use App\Domain\Shared\Message\Models\Message;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\Shared\Sms\Contracts\SmsGateway;
use App\Domain\Shared\Sms\Rules\AllowedCallingCode;
use App\Domain\User\Models\User;
use App\Domain\User\Rules\PhoneNumber;
use App\Domain\User\Support\Preferences;
use App\Livewire\Pages\Shared\MessageModal;
use Dom\HTMLDocument;
use Livewire\Livewire;
use Tests\Fixtures\Gateways\FakeGateway;
use Tests\Fixtures\Notifications\LetterIssued;
use Tests\Fixtures\Notifications\LetterReady;

beforeEach(function (): void {
    config(['system.sms.calling_codes' => ['+60']]);
    $this->seed(PermissionSeeder::class);
    $this->viewer = User::factory()->create();
    grantPermissions($this->viewer, 'system.access', 'system.logs.messages.view');
    $this->actingAs($this->viewer);
});

function resendableMail(): Message
{
    User::factory()->create()->notify(new LetterIssued);

    return Message::query()->sole();
}

test('the modal shows the email, its failure reason, and its suggestion', function (): void {
    $message = Message::factory()->failed()->create(['subject' => 'Letter issued']);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee('Letter issued')
        ->assertSee(__('message/messages.reasons.connection_failed.label'))
        ->assertSee(__('message/messages.reasons.connection_failed.suggestion'))
        ->assertSeeHtml('font-mono')
        ->assertSee('Connection could not be established.');
});

test('the modal of an sms has the channel as its heading and shows its text', function (): void {
    $message = Message::factory()->sms()->create(['text_body' => 'Your letter is ready.']);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSeeInOrder(['SMS', __('message/messages.text'), 'Your letter is ready.'])
        ->assertDontSee(__('message/messages.no_subject'))
        ->assertDontSee(__('message/messages.body'));
});

test('the modal of an sms without a text says that the app does not keep the text', function (): void {
    $message = Message::factory()->sms()->create(['text_body' => null]);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee(__('message/messages.no_text'))
        ->assertDontSee(__('message/messages.no_body'));
});

test('the modal of a message that staff resent lists its resends with their statuses, the oldest first', function (): void {
    $first = Message::factory()->failed()->create();
    $failed = Message::factory()->failed()->create(['resend_of_id' => $first->id]);
    $sent = Message::factory()->create(['resend_of_id' => $first->id]);

    Livewire::test(MessageModal::class)
        ->call('show', id: $first->id)
        ->assertSeeInOrder([__('message/messages.started_at'), __('message/messages.resends'), $failed->status->label(), $sent->status->label()])
        ->assertSeeHtmlInOrder(['wire:click="show('.$failed->id.')"', 'wire:click="show('.$sent->id.')"'])
        ->assertDontSee('Created');
});

test('the modal shows an email without a recipient', function (): void {
    $message = Message::factory()->create(['recipient_address' => null, 'subject' => 'Copy only']);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertOk()
        ->assertSee('Copy only');
});

test('a user with system.logs.messages.resend can resend an email to a new address', function (): void {
    grantPermissions($this->viewer, 'system.logs.messages.resend');
    $message = resendableMail();
    $this->mock(ResendMessage::class)->shouldReceive('execute')->once()->withArgs(fn (Message $resent, string $address): bool => $resent->is($message) && $address === 'new@example.com');

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->set('address', 'new@example.com')
        ->call('resend')
        ->assertHasNoErrors();
});

test('a resend needs a valid address', function (string $email, string $rule): void {
    grantPermissions($this->viewer, 'system.logs.messages.resend');
    $message = resendableMail();

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->set('address', $email)
        ->call('resend')
        ->assertHasErrors(['address' => $rule]);

    $this->assertDatabaseCount(Message::class, 1);
})->with([
    'empty' => ['', 'required'],
    'not an address' => ['not an address', 'email'],
    'longer than 255 characters' => [str_repeat('a', 244).'@example.com', 'max'],
]);

function resendableSms(): Message
{
    app()->instance(SmsGateway::class, new FakeGateway);
    User::factory()->create(['phone' => '+60123456789'])->notify(new LetterReady);

    return Message::query()->sole();
}

test('a user with system.logs.messages.resend can resend an sms to another phone number', function (): void {
    grantPermissions($this->viewer, 'system.logs.messages.resend');
    $message = resendableSms();
    $this->mock(ResendMessage::class)->shouldReceive('execute')->once()->withArgs(fn (Message $resent, string $address): bool => $resent->is($message) && $address === '+60111111111');

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSet('address', '+60123456789')
        ->assertSeeHtml('<ui-phone')
        ->set('address', '+60111111111')
        ->call('resend')
        ->assertHasNoErrors();
});

test('a user with system.logs.messages.resend can resend an sms that has a delivery report', function (MessageStatus $status): void {
    grantPermissions($this->viewer, 'system.logs.messages.resend');
    $message = resendableSms();
    $message->update(['status' => $status]);
    $this->mock(ResendMessage::class)->shouldReceive('execute')->once()->withArgs(fn (Message $resent, string $address): bool => $resent->is($message) && $address === '+60111111111');

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->set('address', '+60111111111')
        ->call('resend')
        ->assertHasNoErrors();
})->with([
    'delivered' => [MessageStatus::Delivered],
    'undelivered' => [MessageStatus::Undelivered],
]);

test('a resend of an sms needs a phone number that the app sends sms to', function (string $phone, string $rule): void {
    grantPermissions($this->viewer, 'system.logs.messages.resend');
    $message = resendableSms();

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->set('address', $phone)
        ->call('resend')
        ->assertHasErrors(['address' => $rule]);

    $this->assertDatabaseCount(Message::class, 1);
})->with([
    'empty' => ['', 'required'],
    'an email address' => ['new@example.com', PhoneNumber::class],
    'a calling code outside the list' => ['+6591234567', AllowedCallingCode::class],
]);

test('the error of a resend names the email or the phone number', function (): void {
    grantPermissions($this->viewer, 'system.logs.messages.resend');

    Livewire::test(MessageModal::class)
        ->call('show', id: resendableMail()->id)
        ->assertDontSeeHtml('<ui-phone')
        ->set('address', 'not an address')
        ->call('resend')
        ->assertSee('The email field must be a valid email address.');

    Message::query()->delete();

    Livewire::test(MessageModal::class)
        ->call('show', id: resendableSms()->id)
        ->set('address', 'not a number')
        ->call('resend')
        ->assertSee('The phone number must be an international number, such as +60123456789.');
});

test('a user without system.logs.messages.resend cannot resend an email', function (): void {
    $message = resendableMail();

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertDontSee(__('message/messages.resend_to'))
        ->call('resend')
        ->assertForbidden();

    $this->assertDatabaseCount(Message::class, 1);
});

test('a user with bypass-authorization gets no resend for a message that cannot be resent', function (Closure $message): void {
    grantPermissions($this->viewer, config()->string('system.permissions.bypass-authorization'));
    $message = $message();

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertDontSee(__('message/messages.resend_to'))
        ->call('resend')
        ->assertForbidden();

    $this->assertDatabaseCount(Message::class, 1);
})->with([
    'an sms without a payload' => [fn (): Message => Message::factory()->sms()->create()],
    'an email from a class without the contract' => [fn (): Message => Message::factory()->create()],
    'an email that is still on its way' => [function (): Message {
        $message = resendableMail();
        $message->update(['status' => MessageStatus::Sending]);

        return $message;
    }],
]);

test('the modal does not find an email that does not exist', function (): void {
    Livewire::test(MessageModal::class)
        ->call('show', id: 999)
        ->assertNotFound();
});

test('the modal escapes the subject and the recipient name', function (): void {
    $message = Message::factory()->create(['subject' => '<b>Subject</b>', 'recipient_name' => '<i>Name</i>']);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee('<b>Subject</b>')
        ->assertDontSeeHtml('<b>Subject</b>')
        ->assertDontSeeHtml('<i>Name</i>');
});

test('the modal escapes the text of an sms', function (): void {
    $message = Message::factory()->sms()->create(['text_body' => '<b>Text</b>']);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee('<b>Text</b>')
        ->assertDontSeeHtml('<b>Text</b>');
});

test('the modal needs system.logs.messages.view', function (): void {
    revokePermissions($this->viewer, 'system.logs.messages.view');

    Livewire::test(MessageModal::class)->assertForbidden();
});

test('the modal shows the time, the carrier, and the text of a delivery report', function (): void {
    $message = Message::factory()->delivered()->create([
        'delivery_reported_at' => '2026-11-20 10:00:00',
        'delivery_carrier' => 'Maxis',
        'delivery_description' => 'Handset received the text',
    ]);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee(__('message/messages.delivery.reported_at'))
        ->assertSee(__('message/messages.delivery.carrier'))
        ->assertSee('Maxis')
        ->assertSee(Preferences::current()->datetime($message->delivery_reported_at))
        ->assertSee(__('message/messages.delivery.description'))
        ->assertSee('Handset received the text');
});

test('the modal hides the carrier and the text of a delivery report that lacks them', function (): void {
    $message = Message::factory()->delivered()->create([
        'delivery_reported_at' => '2026-11-20 10:00:00',
        'delivery_carrier' => null,
        'delivery_description' => null,
    ]);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee(__('message/messages.delivery.reported_at'))
        ->assertDontSee(__('message/messages.delivery.carrier'))
        ->assertDontSee(__('message/messages.delivery.description'));
});

test('the modal shows no delivery report for a message without one', function (): void {
    $message = Message::factory()->sms()->create(['delivery_reported_at' => null]);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertDontSee(__('message/messages.delivery.reported_at'))
        ->assertDontSee(__('message/messages.delivery.carrier'))
        ->assertDontSee(__('message/messages.delivery.description'));
});

test('the modal shows the label and the suggestion of the expired reason for an undelivered sms, and no technical message when the error has none', function (): void {
    $message = Message::factory()->undelivered()->create(['error' => ['type' => MessageFailureReason::Expired->value, 'code' => 0, 'message' => '']]);

    Livewire::test(MessageModal::class)
        ->call('show', id: $message->id)
        ->assertSee(MessageFailureReason::Expired->label())
        ->assertSee(MessageFailureReason::Expired->suggestion())
        ->assertDontSeeHtml('font-mono');
});

test('the modal shows the email body inside a sandboxed frame without scripts', function (): void {
    $message = Message::factory()->create(['html_body' => '<p>Hello</p><script>alert(1)</script>']);

    $html = Livewire::test(MessageModal::class)->call('show', id: $message->id)->html();

    $iframe = HTMLDocument::createFromString('<!doctype html><body>'.$html, LIBXML_NOERROR)->querySelector('iframe');
    expect($iframe?->getAttribute('sandbox'))->toBe('')
        ->and($iframe?->getAttribute('srcdoc'))->toBe('<p>Hello</p><script>alert(1)</script>')
        ->and($html)->not->toContain('<script>alert(1)</script>');
});
