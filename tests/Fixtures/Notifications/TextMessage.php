<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use App\Domain\Shared\Sms\Contracts\SmsNotification;
use App\Domain\Shared\Sms\Support\SmsTemplate;
use App\Domain\User\Support\Languages;
use Illuminate\Notifications\Notification;

class TextMessage extends Notification implements SmsNotification
{
    public function __construct(public string $text) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['sms'];
    }

    public function toSms(object $notifiable): SmsTemplate
    {
        Languages::all()->keys()->each(fn (string $language) => trans()->addLines(['fixtures.sms.text' => ':text'], $language));

        return new SmsTemplate('fixtures.sms.text', ['text' => $this->text]);
    }
}
