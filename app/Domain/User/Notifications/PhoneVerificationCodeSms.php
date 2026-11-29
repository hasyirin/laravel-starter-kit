<?php

declare(strict_types=1);

namespace App\Domain\User\Notifications;

use App\Domain\Shared\Message\Concerns\InteractsWithMessageLog;
use App\Domain\Shared\Message\Contracts\HasMessageLog;
use App\Domain\Shared\Sms\Contracts\SmsNotification;
use App\Domain\Shared\Sms\Support\SmsTemplate;
use App\Domain\User\Support\SmsCode;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class PhoneVerificationCodeSms extends Notification implements HasMessageLog, SmsNotification
{
    use InteractsWithMessageLog;

    public function __construct(#[SensitiveParameter] public readonly string $code) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['sms'];
    }

    /**
     * @return list<string>
     */
    public function sensitive(object $notifiable): array
    {
        return [$this->code];
    }

    public function toSms(object $notifiable): SmsTemplate
    {
        return new SmsTemplate('user/phone.sms.verification', [
            'app' => config()->string('app.name'),
            'code' => $this->code,
            'minutes' => SmsCode::MINUTES,
        ]);
    }
}
