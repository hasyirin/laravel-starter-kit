# Sign-in Log

The sign-in log records who used which account, when, how, and from where. It is apart from the audit log and the API log. The [glossary](../GLOSSARY.md#audit) defines the terms: sign-in log, sign-in entry, sign-in method, and sign-in result. See [kit ADR-0026](adr/kit/0026-one-sign-in-log-records-who-used-which-account.md).

## What Makes an Entry

The quoted words are the result, or the event for an entry with no result.

| What happens | Entry |
| --- | --- |
| A user signs in with a password, or signs in right after registration. | "Signed in", method Password. |
| A user signs in with a password and a right two-factor code. | One "signed in" entry at the end, with the two-factor mark. |
| A password is right, but the two-factor code is still to come. | No entry. |
| The password is wrong. | "Wrong password". |
| A deactivated user gives the right password. | "Account not active", method Password. This holds before the two-factor code page too. |
| A deactivated user gives a right two-factor code. | "Account not active", method Password, with the two-factor mark. |
| A deactivated user signs in with a valid passkey. | "Account not active", method Passkey. |
| No user matches the sign-in. | "No matching user", with no user and no email address. |
| A user types a wrong two-factor code. | "Wrong two-factor code". Each wrong code makes one entry. |
| A user signs in with a passkey. | "Signed in", method Passkey. |
| The check of a passkey fails. | "Passkey failed". The response is a validation error on the passkey. |
| The rate limit of the login, the two-factor code, or the passkeys at sign-in locks a user out. | One "locked out" entry for each lockout window. |
| A person or an Action class ends a session. | "Session ended". The entry names who ended it, if anyone was signed in. |
| Staff deactivate a user. | One "session ended" entry for each session of the user. Each entry names the staff member. |
| A session reaches the idle limit or the maximum. | "Session expired". |
| A user signs out. | "Sign-out". |
| An impersonator starts or stops an impersonation. | One entry for each. |
| A user resets a password. | No entry, because the reset does not sign the user in. |

A deactivated user with a right password or a valid passkey sees "Your account is not active." With a wrong password, the user gets the normal message.

The "locked out" entry finds its user through the user provider of the guard, as the login and the "wrong password" entry do. If an app finds users in an authenticateUsing callback of Fortify, the "locked out" entry does not use that callback. In that case, replace the user provider instead.

An entry of an impersonation start or stop names the impersonated user as its user and the impersonator as its impersonator. Each other entry during an impersonation also names the impersonator. See [kit ADR-0008](adr/kit/0008-impersonation-keeps-the-impersonated-user-as-the-actor.md).

## What an Entry Holds

`sign_in_entries` holds one row for each entry:

- `event`: sign-in, failed sign-in, sign-out, impersonation started, impersonation stopped, session ended, or session expired.
- `result`: signed in, wrong password, no matching user, wrong two-factor code, passkey failed, locked out, or account not active. An app can add its own results. A sign-out, an impersonation entry, and a session entry have no result.
- `method`: Password or Passkey. An app can add its own methods. An entry can have no method.
- `two_factor`: on when the entry is for a two-factor step.
- `user_id` and `impersonator_id`. A row keeps its user after the user is deleted.
- `ended_by_id`: who ended the session, for a "session ended" entry. It can be empty when nobody was signed in, for example when a job or a console command ends the session. A reset of a forgotten password names the user. An expired session has none. The tables show it in the optional column "Ended by".
- `ip_address`, `user_agent`, and `trace_id` of the request. Behind a proxy that `TRUSTED_PROXIES` does not name, the log stores the IP address of the proxy. See [Trusted Proxies](api.md#trusted-proxies).

The sign-in log never stores the email address of a failed sign-in. An email address can identify a person who has no account. It can also hold a password that a user typed into the wrong field. The IP address already shows an attack from one place.

The rows do not go to the audit log. See [Sessions](sessions.md) for the end of a session.

## Read the Sign-in Log

- **System page**: `system.logs.sign-ins` opens the page at `/system/logs/sign-ins`. It needs `system.access` and `system.logs.sign-ins.view`. Filter the list by user, result, IP address, and date. The user filter also matches the impersonator.
- **User page**: the sign-in log tab of a user in the internal area shows the entries of the user, and the entries of the user as an impersonator. It needs `internal.controls.users.view-sign-in-log`. It also needs the permissions of the user page: `internal.access`, and `internal.controls.users.view` or `internal.controls.users.view-any` unless the record is the user's own.
- **Security settings**: each user sees their own sign-ins and failed sign-ins of the last 30 days. This needs no permission.

See [Permissions](modules/permission.md).

## Retention

`SIGN_IN_LOG_RETENTION_DAYS` sets how many days the log keeps an entry. The default is 365. If you set it to an empty value, the log keeps every entry.

`ApplySignInLogRetention` runs each day on `SIGN_IN_LOG_QUEUE_CONNECTION`. It writes the older entries to a JSONL file in the folder sign-in-log on the `SIGN_IN_LOG_ARCHIVE_DISK` disk. The default disk is `local`. Then it deletes the entries. It handles 5,000 entries in each job, and it starts a new job for the rest.

## Add a Method or a Result

Do not edit `SignInMethod` or `SignInResult`. They are kit files, and each pull from the kit then conflicts. Write an enum in the app instead. See [kit ADR-0028](adr/kit/0028-apps-add-sign-in-methods-and-results-in-their-own-enums.md).

1. Write a string-backed enum that implements `IsSignInMethod` or `IsSignInResult`. Use the kit traits `EnumExtension` and `InteractsWithLabel`. A result also uses `InteractsWithColor`.
    - A method needs `label()` and `fromRoute()`. `fromRoute()` returns the case for a route name, or null.
    - A result needs `label()` and `color()`.

    ```php
    enum SsoSignInMethod: string implements IsSignInMethod
    {
        use EnumExtension, InteractsWithLabel;

        case Sso = 'sso';

        public function label(): string
        {
            return (string) __("sso/sign-in.methods.$this->value");
        }

        public static function fromRoute(?string $routeName): ?self
        {
            return match ($routeName) {
                'sso.callback' => self::Sso,
                default => null,
            };
        }
    }
    ```

2. Add the class to `system.sign_in_log.methods` or `system.sign_in_log.results` in `config/system.php`. For methods, the order of the list sets the order in which the kit asks `fromRoute()`. For results, it sets the order of the result filter.
3. Keep the labels in a lang file of the app, in both `lang/en` and `lang/ms`. Do not put them in the sign-in log lang files, because those are kit files.

Both keys `system.sign_in_log.methods` and `system.sign_in_log.results` must exist in `config/system.php`. They must list the kit enums `SignInMethod` and `SignInResult`. If an app keeps an older `config/system.php` without them, every sign-in and every read of a sign-in entry throws an exception. When you pull this kit change, add both keys.

Each value must be unique within the same list. A method and a result may share a value. A clash throws an exception when the app uses the log. Each sign-in and each failed sign-in records an entry with a result, so a clash breaks sign-in. Entries with no method and no result still record. These are a sign-out, an ended or expired session, and an impersonation. The tests of the kit read the real config, so the tests of the app find a clash before a deploy. An enum that is not in the list also throws an exception when the app records it or names it.

Never change the value of a case that has stored entries. If no enum in the list knows a stored value, the entry has no method or result in code. The tables show the stored value. `toArray()` and the archive of pruned entries keep it.

### Name the Method

A successful sign-in gets its method from the route name. On the login event of Laravel, the `RecordSignIn` listener asks `SignInMethods::current()`. A sign-in through a route that no `fromRoute()` maps gets an entry with no method.

If one route name is not enough, name the method in the code. Examples are a callback controller of an identity provider, a local stand-in route, and a Livewire component. Call `SignInMethods::signingInWith()` before the sign-in, in the same request as the sign-in:

```php
SignInMethods::signingInWith(SsoSignInMethod::Sso);

auth()->guard('web')->login($user);
```

`SignInMethods::current()` uses the method you named first. If you named none, it asks `fromRoute()` of each enum in the list, in the order of the config. It uses the first match.

### Record a Result

For a failure in the app, call `RecordSignInEntry` with the event, the result, the user, and the method. For example, call it in the callback controller of an identity provider when the controller refuses a sign-in. No Failed event of Laravel fires there, so the kit adds no second entry:

```php
RecordSignInEntry::make()->execute(SignInEvent::FailedSignIn, SsoSignInResult::TwoFactorRequired, $user, SsoSignInMethod::Sso);
```

The same call works in the `authenticateUsing` callback of Fortify. That callback runs for the password sign-in, so the method is `SignInMethod::Password`.

In an `authenticateUsing` callback, record each refusal yourself and throw your own `Illuminate\Validation\ValidationException`. Never return null. There are two reasons:

- If the callback returns null, Fortify fires the Failed event with no user. Then `RecordFailedSignIn` logs even an ordinary wrong password as "No matching user", with no user.
- A thrown validation exception skips the login rate limiter of Fortify. If the refusal must count toward the lockout, call `Laravel\Fortify\LoginRateLimiter::increment()` in the callback.

The Action class takes the impersonator and the trace ID from Context, and the IP address and the user agent from the request. A call outside a web request, such as in a queued job or a console command, stores no IP address and no user agent.
