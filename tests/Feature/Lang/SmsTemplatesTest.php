<?php

declare(strict_types=1);

use App\Domain\Shared\Sms\Contracts\SmsNotification;
use App\Domain\Shared\Sms\Support\SmsContent;
use App\Domain\Shared\Sms\Support\SmsTemplate;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\PasswordResetCodeSms;
use App\Domain\User\Notifications\PhoneVerificationCodeSms;
use App\Domain\User\Support\Languages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * @return Collection<string, string>
 */
function smsTemplateLines(string $language): Collection
{
    /** @var Collection<string, string> $lines */
    $lines = collect(File::allFiles(lang_path($language)))
        ->mapWithKeys(function (SplFileInfo $file): array {
            $translations = require $file->getPathname();

            if (! is_array($translations) || ! is_array($translations['sms'] ?? null)) {
                return [];
            }

            $group = str($file->getRelativePathname())->beforeLast('.php')->value();

            return collect($translations['sms'])
                ->dot()
                ->mapWithKeys(fn (mixed $line, int|string $name): array => ["{$group}.sms.{$name}" => $line])
                ->all();
        });

    return $lines;
}

/**
 * @return array<string, string|int>
 */
function smsTemplateExampleValues(string $line): array
{
    /** @var Collection<int, string> $blanks */
    $blanks = str($line)->matchAll('/:([a-z_]+)/')->unique();

    return $blanks
        ->mapWithKeys(fn (string $blank): array => [$blank => match ($blank) {
            'app' => config()->string('app.name'),
            'code' => '123456',
            'minutes' => 10,
            default => 'Example',
        }])
        ->all();
}

test('each sms template renders in each language with no blank left and no prohibited content', function (): void {
    Languages::all()->keys()->each(function (string $language): void {
        app()->setLocale($language);
        $lines = smsTemplateLines($language);

        expect($lines)->not->toBeEmpty("lang/{$language} has no SMS template");

        $lines->each(function (string $line, string $key) use ($language): void {
            $text = new SmsTemplate($key, smsTemplateExampleValues($line))->render();

            expect($text)->not->toMatch('/:[a-z_]+/i', "The SMS template {$key} keeps a blank in {$language}")
                ->and(SmsContent::prohibited($text))->toBeNull("The SMS template {$key} has prohibited content in {$language}");
        });
    });
});

test('a blank in an sms template is in lower case, so the hidden marker still covers a secret with letters', function (): void {
    Languages::all()->keys()->each(function (string $language): void {
        $capitalized = smsTemplateLines($language)
            ->filter(fn (string $line): bool => str($line)->isMatch('/:[a-z_]*[A-Z]/'))
            ->keys();

        expect($capitalized->all())->toBe([], "SMS templates of lang/{$language} with a blank that is not in lower case");
    });
});

test('each sms of the kit renders in each language with no blank left and no prohibited content', function (SmsNotification $notification): void {
    $user = User::factory()->make();

    Languages::all()->keys()->each(function (string $language) use ($notification, $user): void {
        app()->setLocale($language);

        $text = $notification->toSms($user)->render();

        expect($text)->not->toMatch('/:[a-z_]+/i', $notification::class." keeps a blank in {$language}")
            ->and(SmsContent::prohibited($text))->toBeNull($notification::class." has prohibited content in {$language}");
    });
})->with([
    'phone verification' => fn (): SmsNotification => new PhoneVerificationCodeSms('123456'),
    'password reset' => fn (): SmsNotification => new PasswordResetCodeSms('123456'),
]);
