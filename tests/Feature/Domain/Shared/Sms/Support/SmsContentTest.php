<?php

declare(strict_types=1);

use App\Domain\Shared\Sms\Support\SmsContent;

test('a text gets the kind of prohibited content that the check finds first, or null when it has none', function (string $text, ?string $kind): void {
    expect(SmsContent::prohibited($text))->toBe($kind);
})->with([
    'the phone verification sms' => ['Your App code is 123456. It expires in 10 minutes.', null],
    'the password reset sms' => ['Your App password reset code is 123456. It expires in 10 minutes.', null],
    'the Malay phone verification sms' => ['Kod App anda ialah 123456. Kod ini luput dalam 10 minit.', null],
    'the Malay password reset sms' => ['Kod tetapan semula kata laluan App anda ialah 123456. Kod ini luput dalam 10 minit.', null],
    'a link with a scheme' => ['Pay at https://pay.example.my/abc', 'link'],
    'a short link' => ['Pay at bit.ly/abc', 'link'],
    'an email address' => ['Email admin@mbsj.gov.my', 'link'],
    'a company name with a dot' => ['ABC Sdn.Bhd has approved it', 'link'],
    'a sentence without a space after its dot' => ['Permit approved.Thank you', 'link'],
    'an app name with a domain' => ['Your eLesen.my code is 123456.', 'link'],
    'a link that starts with www' => ['Visit WWW.example.com', 'link'],
    'a reference with slashes' => ['Ref MBSJ/2026/000123', null],
    'a long reference number' => ['Ref 20261129001', null],
    'an identity card number' => ['IC 900101-14-5678', null],
    'an amount' => ['Amount RM1,250.50', null],
    'a time and a date' => ['Come at 10.30am on 29/11/2026', null],
    'a number after No.' => ['Go to lot No.12', null],
    'a date and a time with a dot' => ['Come on 01-12-2026 10.30am', null],
    'a date and a time with a space before am' => ['Come on 05-12-2026 9.00 am', null],
    'a date and a Malay time' => ['Hadir pada 09-11-2026 2 petang', null],
    'a date alone' => ['Come on 01-12-2026', null],
    'a reference number that starts with 00' => ['No. rujukan 000123456', null],
    'a reference with a slash and 00' => ['Ref 2026/000123456', null],
    'a mobile number' => ['Ref 0123456789', 'phone number'],
    'a 011 number with the calling code and a space' => ['Call +60 11-2345 6789', 'phone number'],
    'a 011 number with the calling code' => ['Call +6011-2345 6789', 'phone number'],
    'a number with a short group after the calling code' => ['Call +60 12-345 6789', 'phone number'],
    'a landline number with one digit after the calling code' => ['Call +60 3-1234 5678', 'phone number'],
    'a landline number with an area code in parentheses' => ['Call (03) 1234 5678', 'phone number'],
    'a landline number with an area code in parentheses and no space' => ['Call (03)1234 5678', 'phone number'],
    'a landline number with an area code in parentheses and a hyphen' => ['Call (03)-1234 5678', 'phone number'],
    'a landline number with the calling code and an area code in parentheses' => ['Call +60 (3) 1234 5678', 'phone number'],
    'an identity card number that starts with 60' => ['IC 600101-14-5678', 'phone number'],
    'a landline number with spaces and hyphens' => ['Call 03-1234 5678', 'phone number'],
    'a number with the calling code' => ['Call +60123456789', 'phone number'],
    'a 1-300 number' => ['Call 1-300-88-1234', 'phone number'],
    'a 1-800 number' => ['Call 1800 88 1234', 'phone number'],
    'a number with too many digits' => ['Ref 0123456789012', null],
    'an identity card number that starts with 0' => ['IC 010101-14-5678', null],
    'a number inside a word' => ['Ref AB0123456789', null],
    'a request for an identity card number' => ['Reply with your IC number', 'request for personal data'],
    'a Malay request for a password' => ['Sila hantar kata laluan anda', 'request for personal data'],
    'a request for a name' => ['Confirm your name', 'request for personal data'],
    'a Malay request for a bank account' => ['Sila nyatakan akaun bank anda', 'request for personal data'],
    'a warning that names a request' => ['Never share your password with anyone', 'request for personal data'],
    'a noun before its verb' => ['Your PIN, please send it now', 'request for personal data'],
    'a request in upper case' => ['SEND YOUR OTP', 'request for personal data'],
    'a Malay request with kemaskini' => ['Sila kemaskini nama anda', 'request for personal data'],
    'a request for an IC' => ['Reply with your IC', 'request for personal data'],
    'a Malay request for no. IC' => ['Sila nyatakan no. IC anda', 'request for personal data'],
    'a Malay request for no kad pengenalan' => ['Hantar no kad pengenalan', 'request for personal data'],
    'a Malay request for no. akaun' => ['Maklumkan no. akaun anda', 'request for personal data'],
    'a sentence that ends with NO' => ['Reply YES or NO. Your password was changed', null],
    'a request in the sentence after no.' => ['Answer no. Send the form, name it later', 'request for personal data'],
    'a form number after no.' => ['Sila isi borang no. 3. Terima kasih', null],
    'a Malay request to fill in a form' => ['Sila isi borang di kaunter', null],
    'a Malay warning that names a request' => ['Jangan kongsi OTP anda', 'request for personal data'],
    'a word without a request' => ['Your password was changed', null],
    'a noun inside a word' => ['Pembayaran pertama anda telah diterima', null],
    'a noun inside a longer word' => ['Send the list, namely the forms', null],
    'a verb inside a longer word' => ['The name given is on file', null],
    'a verb and a noun in two sentences' => ['Send the form. Your password was changed', null],
    'a Malay verb inside a longer word' => ['Nama anda diberikan kepada pegawai', null],
]);

test('a long text is checked in a short time', function (string $text): void {
    $started = hrtime(true);

    SmsContent::prohibited($text);

    expect((hrtime(true) - $started) / 1e6)->toBeLessThan(250);
})->with([
    'many words' => [str_repeat('send the form and wait ', 2000)],
    'many digits with separators' => [str_repeat('0 1-', 5000)],
    'many dots' => [str_repeat('a.', 10000)],
    'many letters' => [str_repeat('a', 20000)],
]);
