<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use App\Domain\Shared\Message\Notifications\Notification;
use App\Domain\Shared\Sms\Contracts\SmsNotification;
use App\Domain\Shared\Sms\Support\SmsTemplate;
use App\Domain\User\Support\Languages;
use Illuminate\Notifications\Messages\MailMessage;

class LetterReady extends Notification implements SmsNotification
{
    /**
     * @param  list<string>  $channels
     */
    public function __construct(public ?string $secret = null, public array $channels = ['sms']) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    /**
     * @return list<string>
     */
    public function sensitive(object $notifiable): array
    {
        if ($this->secret === null) {
            return [];
        }

        return [$this->secret];
    }

    public function toSms(object $notifiable): SmsTemplate
    {
        Languages::all()->keys()->each(fn (string $language) => trans()->addLines(['fixtures.sms.letter_ready' => ':text'], $language));

        $text = 'Your letter is ready.';

        if ($this->secret !== null) {
            $text = "Your letter is ready. Collect it with code {$this->secret}.";
        }

        return new SmsTemplate('fixtures.sms.letter_ready', ['text' => $text]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return new MailMessage()->subject('Letter ready')->line('Your letter is ready.');
    }
}
