<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Domain\User\Support\Languages;
use Closure;
use DateTimeZone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveUserPreferences
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $timezone = $this->browserTimezone($request);
        $locale = $this->browserLocale($request);
        $language = Languages::firstListed([$request->cookie('language'), ...$this->browserLanguages($request)]);
        $user = auth()->user();

        if ($user instanceof User && ! Impersonation::active()) {
            $missing = collect([
                'timezone' => $user->timezone === null ? $timezone : null,
                'language' => $user->language === null ? $language : null,
                'locale' => $user->locale === null ? $locale : null,
            ])->filter();

            if ($missing->isNotEmpty()) {
                $user->forceFill($missing->all())->saveQuietly();
            }
        }

        context()->addHidden([
            'timezone' => ($user instanceof User ? $user->timezone : null) ?? $timezone ?? config()->string('system.timezone'),
            'locale' => ($user instanceof User ? $user->locale : null) ?? $locale ?? config()->string('system.locale'),
            'browser_preferences_missing' => $user instanceof User && $this->browserPreferencesMissing($request, $user, $language),
        ]);

        app()->setLocale(Languages::firstListed([$user?->language, $language]) ?? Languages::default());

        return $next($request);
    }

    private function browserPreferencesMissing(Request $request, User $user, ?string $language): bool
    {
        if ($user->timezone === null && ! $request->hasCookie('timezone')) {
            return true;
        }

        if ($request->hasCookie('locale')) {
            return false;
        }

        return $user->locale === null || ($user->language === null && $language === null);
    }

    /**
     * Chrome reports some zones by their old names, such as `Asia/Calcutta`, which PHP lists as `Asia/Kolkata`.
     * `UTC` stays as it is, because its IANA name, `Etc/UTC`, is not in the list of PHP.
     * PHP has `intltz_get_iana_id()` only with ICU 74 or later. With an older ICU, an old name falls back to the default zone.
     */
    private function browserTimezone(Request $request): ?string
    {
        $timezone = $request->cookie('timezone');

        if (! is_string($timezone)) {
            return null;
        }

        foreach ([function_exists('intltz_get_iana_id') ? intltz_get_iana_id($timezone) : false, $timezone] as $candidate) {
            if (is_string($candidate) && in_array($candidate, DateTimeZone::listIdentifiers(), true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function browserLanguages(Request $request): array
    {
        $cookie = $request->cookie('locale');

        return str(is_string($cookie) ? $cookie : '')
            ->lower()
            ->explode(',')
            ->map(fn (string $language): string => str($language)->trim()->before('-')->value())
            ->all();
    }

    /**
     * The cookie lists the browser languages in order. The first one with a supported locale wins,
     * then the first one whose language matches a supported locale, such as `en-SG` for `en-MY`.
     */
    private function browserLocale(Request $request): ?string
    {
        $cookie = $request->cookie('locale');
        $languages = collect(explode(',', strtolower(is_string($cookie) ? $cookie : '')))
            ->map(fn (string $language): string => trim($language))
            ->all();
        $locales = collect(config()->array('system.locales'))
            ->filter(fn (mixed $locale): bool => is_string($locale))
            ->all();

        foreach ([false, true] as $byLanguage) {
            foreach ($languages as $language) {
                foreach ($locales as $locale) {
                    $candidate = strtolower($locale);

                    if ($byLanguage ? explode('-', $candidate)[0] === explode('-', $language)[0] : $candidate === $language) {
                        return $locale;
                    }
                }
            }
        }

        return null;
    }
}
