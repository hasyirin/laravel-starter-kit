<?php

declare(strict_types=1);

namespace App\Domain\Shared\Sms\Support;

use SensitiveParameter;

final class SmsContent
{
    private const string LINK = '~https?://|(?<![\p{L}\p{N}])www\.|[\p{L}\p{N}]\.\p{L}{2}~iu';

    private const string PHONE_NUMBER_SEPARATOR = '(?:-|\)[ -]?| (?!\p{N}{1,2}(?!\p{N}) *[.:\p{L}]))?';

    private const string PHONE_NUMBER = '~(?<![\p{L}\p{N}]|\p{N}-)(?:(?:\+?60[ -]?\(?|0(?=[1-9]))\p{N}(?:'.self::PHONE_NUMBER_SEPARATOR.'\p{N}){7,9}|1[ -]?[38]00(?:[ -]?\p{N}){6})(?!-?[\p{L}\p{N}])~u';

    private const string SENTENCE_END = '~(?!(?<=(?<![\p{L}\p{N}])no)\.\s*(?:ic|kad|akaun)(?![\p{L}\p{N}]))[.!?]+|\n+~iu';

    private const string REQUEST_VERB = '~(?<![\p{L}\p{N}])(?:send|reply|provide|give|share|confirm|update|verify|enter|submit|hantar|balas|berikan|beri|kongsi|sahkan|kemas\s*kini|masukkan|nyatakan|isi|maklumkan|kemukakan)(?![\p{L}\p{N}])~iu';

    private const string PERSONAL_DATA = '~(?<![\p{L}\p{N}])(?:password|pin|otp|tac|ic|nric|mykad|account\s+number|bank\s+account|card\s+number|cvv|name|kata\s+laluan|(?:nombor|no\.?)\s+(?:kad\s+pengenalan|akaun|kad)|akaun\s+bank|nama)(?![\p{L}\p{N}])~iu';

    public static function prohibited(#[SensitiveParameter] string $text): ?string
    {
        if (str($text)->isMatch(self::LINK)) {
            return 'link';
        }

        if (str($text)->isMatch(self::PHONE_NUMBER)) {
            return 'phone number';
        }

        $request = str($text)
            ->split(self::SENTENCE_END)
            ->contains(fn (#[SensitiveParameter] string $sentence): bool => str($sentence)->isMatch(self::REQUEST_VERB) && str($sentence)->isMatch(self::PERSONAL_DATA));

        if ($request) {
            return 'request for personal data';
        }

        return null;
    }
}
