<?php

declare(strict_types=1);

namespace App\Domain\Shared\Sms\Contracts;

use App\Domain\Shared\Sms\Support\SmsTemplate;

interface SmsNotification
{
    public function toSms(object $notifiable): SmsTemplate;
}
