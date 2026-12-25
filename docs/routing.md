# Routes and Access Areas

The app has four areas, and each area has its own route file. A fifth file, `routes/local.php`, holds tools for developers, and it is not an area. `routes/web.php` loads the five files and gives each one its middleware, URL prefix, and route name prefix. All five also get the `web` middleware group.

| Area     | File                  | Who can open it              | URL prefix  | Name prefix | Middleware                                                  |
|----------|-----------------------|------------------------------|-------------|-------------|-------------------------------------------------------------|
| Guest    | `routes/guest.php`    | Everyone                     | None        | None        | None                                                        |
| App      | `routes/app.php`      | Signed-in users              | None        | None        | `auth`                                                      |
| Internal | `routes/internal.php` | Users with `internal.access` | `/internal` | `internal.` | `auth`, `verified`, `phone.verified`, `can:internal.access` |
| System   | `routes/system.php`   | Users with `system.access`   | `/system`   | `system.`   | `auth`, `verified`, `phone.verified`, `can:system.access`   |

The API has its own file, `routes/api.php`, and it is not an area. `bootstrap/app.php` loads it with the `api` middleware group and the URL prefix `/api`. See API Routes, below.

Fortify registers the routes for login, registration, password reset, email verification, two-factor authentication, and passkeys. Do not add them to `guest.php`.

The Fortify routes that set up, show, and remove two-factor authentication and passkeys need a verified email address and phone number, like the Security tab. `FortifyServiceProvider::requireVerificationForOwnSignInMethods()` adds the `verified` and `phone.verified` middleware to them. If a route has `password.confirm`, the two middleware go before it. Otherwise, they go at the end.

Sessions end at once when a password changes or is reset, and when a user is deleted or deactivated. The Action classes `UpdatePassword`, `ResetForgottenPassword`, `UpdateUser`, `DeleteUser`, `DeleteOtherUser`, and `DeactivateUser` call `EndAllSessions`. See [Sessions](sessions.md). `TrackSession` is in the `web` group too. It keeps the row of each session in `user_sessions`, and it signs out a session whose row is gone or past its maximum.

`bootstrap/app.php` also adds the `auth.session` middleware to the `web` group with Laravel's `authenticateSessions()`. It is a backstop. At sign-in, the session gets a hash of the user's password. On each request, the middleware compares that hash with the user's current password. If the two differ, the middleware signs the session out and sends the user to the login page. So a password change that bypasses the Action classes still ends the other sessions at their next request.

The session that changed the password stays signed in, because `EndAllSessions` leaves it out. The `auth.session` middleware also keeps it, because the middleware stores the hash of `auth()->user()` again after each response. So code that changes the password of the signed-in user must change `auth()->user()` itself, or refresh it after the commit. `UpdateUser` refreshes `$actor` after the commit when a staff member changes their own record.

`DeactivateUser` also ends the sessions where someone impersonates the user, and the sessions where the user impersonates someone. `ActivateUser` does not bring sessions back, so the user signs in again. Staff cannot impersonate a deactivated user.

### Registration

Registration is off by default, because most apps are for staff, and staff create their users. To let people sign up, add `Feature::Registration` to `system.features` in `config/system.php`. The login page then shows a sign-up link.

The `guest-forms` limiter lets each IP address send the registration form and the reset link form five times a minute. `config/fortify.php` adds it to every Fortify route, and it skips the other routes. If an app lets the public sign up, also add a captcha, such as Cloudflare Turnstile, to the registration form. The limit slows bots down, but it does not stop them.

### Turn User Creation Off

Some apps get all their users from an outside identity provider. To turn off the page where staff create users, remove `Feature::UserCreation` from `system.features` in `config/system.php`. Then:

- The create user page has no route, and its address answers 404.
- The users page has no create button.
- Staff can still change users and give them roles.
- The permission `internal.controls.users.create` stays on the role and user pages, and it does nothing.

With cached routes, run `php artisan route:clear` after a change to the list.

The list must name the feature. If an app has its own list and wants to keep the page, add `Feature::UserCreation` to the list when you pull this change.

## Choose the Area

- **Guest**: pages and endpoints that everyone must reach, signed in or not. Examples are the home page and `/.well-known/passkey-endpoints`. Do not add the `guest` middleware to the group of this file. That middleware sends signed-in users away, so the other routes would stop working for them. A page only for signed-out users, such as `/forgot-password/sms`, adds it to its own route, as Fortify's routes do.
- **App**: pages for every signed-in user, such as the dashboard, and the `media.show` route, which serves stored files (see [File Upload](components/file-upload.md#stored-files)). Add the `verified` and `phone.verified` middleware to a route that needs a verified email address and phone number.
- **Internal**: the daily work of the staff, such as users, roles, orders, and reports.
- **System**: the tools that run the app, such as Horizon.

Put tools for developers, such as the live component docs at `/docs/components`, in `routes/local.php`. Everyone can open them in the local environment, and the routes get no URL or name prefix. In every other environment, `EnsureLocalEnvironment` answers 404, so these routes stay registered but never open in production.

## Add a Route

Write the route without the prefixes of its area. The group in `routes/web.php` adds them:

```php
// routes/internal.php
Route::livewire('orders', Orders\Index::class)->name('orders.index');

// URL: /internal/orders
// Name: internal.orders.index
```

When an area grows, give each module its own file in a folder named after the area. Load that file from the area file:

```php
// routes/internal.php
Route::prefix('orders')->name('orders.')->group(__DIR__.'/internal/orders.php');
```

Put page tests in `tests/Feature/Pages/`. The internal and system areas have their own folders: `tests/Feature/Pages/Internal/` and `tests/Feature/Pages/System/`.

## Give Access

- `config/system.php` defines `internal.access` and `system.access`. `PermissionSeeder` creates them.
- A user gets their permissions from their active profile, and from roles and permissions given to the user directly. See [Profiles](modules/permission.md#profiles).
- The two areas are separate. `system.access` does not open the internal area, so give both permissions to a user who needs both areas.
- The `system-admin` role has the `bypass-authorization` permission. Its users pass every check, so they can open both areas.
- `internal.controls.users.update-status` lets a user deactivate and activate other users. A user cannot change their own status. A user without `bypass-authorization` cannot change the status of a user with it.
- `internal.controls.users.update-two-factor` lets a user reset the two-factor authentication of other users. A user cannot reset their own, also with `bypass-authorization`. A user without `bypass-authorization` cannot reset a user with it. See [Staff Reset Two-Factor Authentication](identity-confirmation.md#staff-reset-two-factor-authentication).
- `internal.controls.users.update-roles` and `internal.controls.users.update-permissions` let a user change the roles and the direct permissions of other users. A user cannot change their own, unless they have `bypass-authorization`. Nobody can remove their own bypass role or their own `bypass-authorization`.
- During an impersonation, the impersonated user is the actor (see [kit ADR-0008](adr/kit/0008-impersonation-keeps-the-impersonated-user-as-the-actor.md)). The rules on your own account then protect the account of the impersonator too. So the impersonator cannot make a change to their own account through the impersonation that they cannot make as themselves. Examples are a change of their own status, a change of their own roles or permissions without bypass, and a reset of their own two-factor authentication. Another is the removal of their own bypass, from their account or from a role that they hold. The delete action on their own row of the users index and the revoke of their own passkeys are refused too. Other users and roles stay open as usual. `Impersonation::targetsSelf()` and `Impersonation::selfHolds()` hold these checks.
- Other permissions control the parts of each area. The roles, users, organizations, and geography pages use `internal.controls.roles.*`, `internal.controls.users.*`, `internal.controls.organizations.*`, and `internal.controls.geography.*`. Horizon uses `system.horizon.view`. The API client pages use `system.api-clients.*`. The API log uses `system.logs.api.view`, and the sign-in log uses `system.logs.sign-ins.view`.

## Deactivation

Staff with `internal.controls.users.update-status` deactivate and activate a user on the internal user page. To deactivate a user, staff give a reason and confirm their identity. To activate a user, they confirm their identity. See [Identity Confirmation](identity-confirmation.md).

A deactivated user cannot sign in and gets no password reset. For the permission rule and the bypass rule, see [Give Access](#give-access). For the sessions, see [Routes and Access Areas](#routes-and-access-areas) and [Sessions](sessions.md).

## After Login

After each sign-in step, the app sends the user to the home page of the highest area that they can open. The steps are sign-in (password, two-factor code, and passkey), registration, email verification, phone verification, and identity confirmation. The `guest` middleware and the link on the welcome page use the same rule.

| The user has                          | The app sends them to                                                                        |
|---------------------------------------|----------------------------------------------------------------------------------------------|
| `system.access` and `internal.access` | The system dashboard, `/system`                                                              |
| `system.access` only                  | The system dashboard, `/system`                                                              |
| `internal.access` only                | The internal dashboard, `/internal`                                                          |
| Neither                               | The home page of the app area, the route in `system.app_home_route`, by default `/dashboard` |

If the user tried to open a page before the step, the app sends them to that page instead.

On a settings page, a user with a verified email address who asks for a new verification link goes to the home page of the current area, or to the page that they wanted to open.

The responses of the Fortify and passkey steps are in `app/Http/Responses`, and `FortifyServiceProvider` binds them. `VerifyPhone` and the `redirectUsersTo()` call in `bootstrap/app.php` also use `LoginResponse::home()`. `LoginResponse::home()` sets the order. No kit flow uses `home` in `config/fortify.php`. See [kit ADR-0031](adr/kit/0031-each-sign-in-step-goes-to-the-home-page-of-the-highest-area.md).

## Home Pages

Each area has one home page. `Area::homeRoute()` gives its route:

- Guest: `home`.
- App: the route in `system.app_home_route`, by default `dashboard`.
- Internal: `internal.dashboard`.
- System: `system.dashboard`.

To rename or remove the dashboard route, change `routes/app.php` and `system.app_home_route` in `config/system.php`. A wrong route name throws only where the kit uses the route: in a link, a redirect, or a test.

## Pages and Layouts

Full-page Livewire components extend `App\Livewire\Pages\Shared\Page`. It gives each page the layout of the area that its route is in:

| Route                                   | Layout                                       |
|-----------------------------------------|----------------------------------------------|
| Routes in `routes/local.php`            | `resources/views/layouts/local.blade.php`    |
| `system.*`                              | `resources/views/layouts/system.blade.php`   |
| `internal.*`                            | `resources/views/layouts/internal.blade.php` |
| Other routes with the `auth` middleware | `resources/views/layouts/app.blade.php`      |
| All other routes                        | `resources/views/layouts/guest.blade.php`    |

`Page` finds a local route by its `EnsureLocalEnvironment` middleware. The local layout works for guests too: it shows the user menu only to a signed-in user. For all other routes, `Page` gets the area from `Area::current()`.

A guest page keeps the guest layout for signed-in users too. A page that more than one area uses gets the layout of each area.

The pages of Fortify, such as login, do not extend `Page`. They use `resources/views/layouts/auth.blade.php`.

The email and phone verification pages use the app layout, because the user is signed in. The user menu then gives a way to Settings and to log out. Each page also links to Settings, where the user can change the address or the number. The email page is the Fortify view `resources/views/livewire/auth/verify-email.blade.php`, and the phone page is `App\Livewire\Auth\VerifyPhone`. Neither extends `Page`.

## Settings Page

The app, internal, and system areas each have one settings page, `App\Livewire\Settings\Index`. `routes/settings.php` defines the page once, and `routes/app.php`, `routes/internal.php`, and `routes/system.php` each load it. So each area gives the page its own URL and route name, and the page opens in the layout of its area:

| Area     | URL                  | Route name          |
|----------|----------------------|---------------------|
| App      | `/settings`          | `settings`          |
| Internal | `/internal/settings` | `internal.settings` |
| System   | `/system/settings`   | `system.settings`   |

The page title is "Settings" on every tab. The page shows the tab set `App\Livewire\Settings\Tabs`, and the URL keeps the tab in `?tab=`:

| Tab              | Slug               | Content                                 | Who can open it                                                                  |
|------------------|--------------------|-----------------------------------------|----------------------------------------------------------------------------------|
| User information | `user-information` | `App\Livewire\Settings\UserInformation` | A signed-in user of the area                                                     |
| Preferences      | `preferences`      | `App\Livewire\Settings\Preferences`     | A signed-in user of the area                                                     |
| Security         | `security`         | `App\Livewire\Settings\Security`        | A user with a verified email address and phone number, after identity confirmation |
| Account          | `account`          | `App\Livewire\Settings\DeleteUserForm`  | A signed-in user of the area                                                     |

When the user changes the email address on the User information tab, the address becomes unverified. The app sends a verification link to the new address. A save with the same address sends no link. The link counts toward the limit of the resend link on the tab: 6 links per minute. At the limit, the save still stores the new address, and the page says when to try again. When staff change the email address of a user with `UpdateUser`, the user also gets a link, without this limit. If email verification is off, no link goes out.

The Preferences tab also holds the Appearance card, under the Preferences card. The card stores the theme in the browser only, so it has no Save button and no rule.

User information is the default tab, so its URL has no `?tab=`. The Security tab of the internal area is `/internal/settings?tab=security`. In code, link to a tab with `route(Area::current()->route('settings'), ['tab' => 'security'])`. `/.well-known/passkey-endpoints` gives the Security tab of the app area, because the guest area has no settings page.

The old settings URLs and their route names stay as redirects to the page with the matching tab: `user-information.edit`, `preferences.edit`, `security.edit`, and `appearance.edit`, also with the prefix of each area. `appearance.edit` leads to the Preferences tab, because the Appearance card is there. A redirect drops the query string of the old URL. Do not link to them in new code.

### How a Tab Protects Its Content

One route cannot carry a rule for each tab. So the route of the page has no rule of its own, and the content of a tab with a rule checks the user:

- `App\Livewire\Concerns\RequiresVerification` gives a component the checks of the `verified` and `phone.verified` middleware. `Security` uses it.
- `Security::mount()` calls `ConfirmsIdentity::ensureIdentityConfirmed()` first. This is the identity confirmation of the tab. See [Identity Confirmation](identity-confirmation.md).

The Fortify routes that do the same work as the Security tab also need a verified email address and phone number. See [Routes and Access Areas](#routes-and-access-areas).

The Account tab has no rule, so a user with an unverified email address can also delete the account. The delete action of `DeleteUserForm` opens the identity confirmation dialog first, if the confirmation is not fresh. See [Identity Confirmation](identity-confirmation.md).

`RequiresVerification` runs at the start of every request of the component. It runs after the `boot()` method of the component, and before `mount()`, the hydrate hooks, each action, and the render. For the snapshot of a lazy or deferred placeholder, `boot()` does not run. The check then runs before each property update, action, event listener, and the render. It sends the request through `EnsureEmailIsVerified` and `EnsurePhoneIsVerified`, and it passes only when both call the next step. Otherwise it throws the response of the middleware, such as the redirect to the email or phone verification page. Know these limits:

- A component with the trait must not declare `$verified`, `ensureVerified()`, or `skipHydrate()`. The trait uses these names.
- The `boot()` method of the component runs before the check. So do not put work that needs a verified user in `boot()`.
- A lazy or deferred component still renders its placeholder for an unverified user. The check runs on the first request of the component.
- Each component that renders inside a protected tab needs the trait itself. `Security`, `App\Livewire\Settings\TwoFactor\RecoveryCodes`, `App\Livewire\DataTables\Settings\PasskeyDataTable`, `App\Livewire\DataTables\Settings\SessionDataTable`, and `App\Livewire\Settings\PasskeyModal` use it.

`ConfirmsIdentity::ensureIdentityConfirmed()` throws a redirect to the identity confirmation page, the `password.confirm` route of Fortify. After the confirmation, the user returns to the Security tab of the same area. A redirect with `$this->redirect()` does not work here. Livewire does not run it for a component that mounts inside an update, such as the content after a tab click. A thrown redirect response works there, and it also stops the render. The identity confirmation runs only in `mount()`. A lazy or deferred placeholder gives the browser a snapshot before `mount()` runs. A request with that snapshot can render the tab without the identity confirmation. So never make the Security tab lazy or deferred. A test in `tests/Feature/Pages/SettingsTest.php` checks this. The confirmation can time out while the page stays open, so each sensitive action still calls `ConfirmsIdentity::identityConfirmed()` first. That call opens a dialog and does not leave the page.

When the passkeys feature is on, the Security tab also lists the passkeys of the user. `App\Livewire\DataTables\Settings\PasskeyDataTable` shows them. Its header has the Passkey button, and each row has the Remove passkey action. `App\Livewire\Settings\PasskeyModal` asks for the name of a new passkey, with the Alpine component `passkeyModal` in `resources/js/components/passkey-modal.js`. The internal user page has its own passkey table. Both tables extend `App\Livewire\DataTables\PasskeyDataTable`.

The Security tab also lists the sessions of the user. `App\Livewire\DataTables\Settings\SessionDataTable` shows them, and each end action opens the identity confirmation dialog if the confirmation is not fresh. See [Sessions](sessions.md).

### Add a Tab

Add a tab to `Tabs::tabs()`, so that all three areas get it. Give it a slug, a label, and its content. If the tab has a rule, its content must check the user itself, as above. See [Tabs](components/tabs.md).

An app that pulls the kit can have its own settings page in the old settings layout, x-settings.layout, with the heading partial partials.settings-heading. The kit removed both. Make such a page a tab in `Tabs::tabs()`.

## Navigation

- The app, internal, and system areas each have a navigation: `app/Livewire/Layouts/*/Navigation.php`. Below the spacer, each navigation links to the other areas:
  - The app navigation links to Internal and System.
  - The internal navigation links to App and System.
  - The system navigation links to App and Internal.
- A navigation shows the Internal or System link only to users who have the matching permission. The App link goes to the home page of the app area, and it always shows.
- In the local environment, each area navigation also shows a Docs link to `/docs/components`.
- The local pages have their own navigation, `app/Livewire/Layouts/Local/Navigation.php`. It lists the component docs pages. Below the spacer, it links to App, Internal, and System, each only for users who can open that area. A guest sees no area links.
- The logo opens the home page of its own area. On the local pages, it opens `/docs/components`.
- Each area has a settings route: `settings`, `internal.settings`, and `system.settings`. Each one opens the settings page of its own area, on the User information tab. The user menu links to the settings route of the current area.
- While the email address or the phone number is unverified, the app navigation disables three items. They are its home item and its Internal and System links. Their routes use the `verified` and `phone.verified` middleware, so each click would lead back to the verification page. The Docs link stays as it is. `App\Livewire\Components\Navigation::unverified()` gives the rule. It is true when `EnsureEmailIsVerified::allows()` or `EnsurePhoneIsVerified::allows()` is false for the signed-in user. A holder of `bypass-authorization` passes both.

### Sidebar or Top Bar

A navigation shows its items in one of two styles, the cases of `App\Livewire\Components\Navigation\Style`:

- `Style::Sidebar` puts the items in a sidebar at the side of the page. The internal, system, and local areas always use it.
- `Style::Topbar` puts the items in a bar at the top of the page. Use it for an app that the public uses, and keep the sidebar for staff.

The app area uses the style in `system.navigation.app`. The default is `Style::Topbar`. To use the sidebar, change the value in `config/system.php`:

```php
'navigation' => [
    'app' => Style::Sidebar,
],
```

Both styles show the same items, from the same `items()` method. In the top bar:

- The logo comes first, then the items, then the user menu. The spacer pushes the items after it to the right, such as the links to the other areas.
- An item with children opens a dropdown. A child with its own children opens a submenu in that dropdown.
- A group with a label opens a dropdown. A group without a label shows a vertical line before its items.
- On small screens, the bar hides the items. The menu button opens them in a drawer that looks like the sidebar.
- A page that fills the `header` section gets a second bar below the top bar.

### Hidden or Disabled Items

An item of `App\Livewire\Components\Navigation\Item` has two arguments that limit it:

- `accessible` hides the item. It takes a bool, a closure, a permission, or an ability with its arguments, such as `['view', $report]`. A guest gets false for a permission or an ability.
- `disabled` shows the item, but the user cannot click it. It takes a bool or a closure. To disable an item by a permission, check the permission in a closure.

The item checks `disabled` only when the item is accessible. So a hidden item never runs its `disabled` closure. A disabled item has no link and is never the current item. In the collapsed sidebar, a hover on it still shows its label.

An item with children is disabled when it is disabled itself, or when all of its visible children are disabled. It then shows as one disabled item, without its children. In the top bar, a group with a label is disabled when all of its items are disabled. It then shows its label as a disabled item, without a dropdown. In the sidebar, the group heading stays as it is, and each of its items shows as disabled.

```php
Item::make(label: 'Reports', icon: 'chart-bar', route: 'reports.index', disabled: fn (): bool => ! auth()->user()?->can('reports.export')),
```

### After You Pull the Disabled Items

The kit changes files that an app often has its own copy of. After you pull, do these steps:

1. In your `App\Livewire\Layouts\App\Navigation`, add `disabled: $this->unverified()` to each item whose route needs a verified user.
2. Merge your copies of `resources/views/livewire/auth/verify-email.blade.php` and `resources/views/livewire/auth/verify-phone.blade.php`. Both now use the app layout.
   The text `auth/verify-email.description` now has the `:email` placeholder. An old copy of the email view shows ":email" as plain text. In your copy, pass the address: `__('auth/verify-email.description', ['email' => auth()->user()->email])`.
3. Merge your copies of the views in `resources/views/partials/navigation`.

### Badges and Colors

An item has three arguments for its look. Each one is optional.

- `badge` shows a number or a short text after the label. A badge of 0 or an empty text shows nothing.
- `badgeColor` gives the badge a color.
- `iconColor` gives the icon a color. The icon keeps the color on hover and on the current page.

Each color is a string with a Flux color name: red, orange, amber, yellow, lime, green, emerald, teal, cyan, sky, blue, indigo, violet, purple, fuchsia, pink, or rose. An item can take the color from a model, such as `App\Domain\User\Enums\UserStatus::color()`. Any other name gives the default look. This includes gray, zinc, and Filament names such as danger. A state gives gray by default, so its color shows as the default look.

The color arguments change nothing in an item that does not use them. After You Pull the Badges lists what else changes in an app that pulls the kit.

In the sidebar and in the top bar, a badge is a small box, and a color changes the box. In a dropdown or a submenu of the top bar, a badge is small gray text at the right end. A color changes only the color of that text.

```php
Item::make(label: 'Requests', icon: 'inbox', iconColor: 'amber', children: [
    Item::make(label: 'Leave', route: 'requests.leave', badge: $pendingLeave, badgeColor: 'red'),
    Item::make(label: 'Claims', route: 'requests.claims', badge: $pendingClaims, badgeColor: 'red'),
]),
```

### The Total of a Parent

A parent is an item with children. It shows a badge by these rules:

- A parent with its own badge always shows it, open or closed.
- A closed parent without its own badge shows a total of its children. `Item::total()` gives the number.
- An open parent without its own badge shows no badge, because its children show their own badges.
- A disabled parent shows as one item. It shows its own badge, or else the total.
- In the collapsed sidebar, the icon button of a parent shows no badge. The heading of its flyout menu shows the own badge, never the total. It shows the label, or the tooltip text of a parent that has one.

`Item::shownBadge()` gives the badge that an item shows: its own badge, or else the total. `Item::shownBadgeColor()` gives the color of that badge.

The total adds what each visible child shows while it is closed:

- A child adds its badge if the badge is a whole number, such as 3 or "12". A text badge, such as "New", adds nothing.
- A number of 10 digits or more adds nothing. So the total always stays a whole number.
- A disabled child adds its badge too. A hidden child adds nothing.
- A child with children adds its own badge if it has one. If that badge is a text, the child adds nothing.
- A child with children and no own badge adds its own total, by the same rules. So no number counts twice.

If no child adds a number, the parent shows no total. The total takes the color of the children that add a number, if they all have the same color. `Item::totalColor()` gives it. If the colors differ, the total is gray. The color of a nested total takes part in this check.

The top bar hides the total of an open dropdown with `in-data-open:invisible`, so the other items do not move. A submenu in a dropdown keeps its total while it is open, because Flux does not mark an open submenu.

### Long Labels

In the sidebar, a label that is too long for its row is cut at the end. A hover or keyboard focus on a cut label then shows the full label in a tooltip. A label that fits shows no tooltip. This applies to items, to children, and to the headings of parents. In the collapsed sidebar, the tooltip of an item works as before.

`resources/js/components/cut-labels.js` measures a label at each hover and each focus. So the tooltip also works for a parent that opens later, after a visit with `wire:navigate`, and when a badge shows or hides.

A tap on a touch screen follows the link and shows no tooltip. If most users of an app have touch screens, turn on wrapping instead.

To let long labels wrap onto more lines, set `system.navigation.wrap_labels` to true in `config/system.php`. The default is false.

```php
'navigation' => [
    'wrap_labels' => true,
],
```

With wrapping, a row with a long label grows, and its icon, badge, and chevron stay in the middle. A row of one line keeps its height, also on small screens and in the collapsed sidebar. A wrapped label is never cut, so it shows no tooltip, unless the item has its own tooltip. The switch applies to the sidebar of each area and to the drawer of the top bar on small screens.

### Short Labels with a Tooltip

An item can take a `tooltip` argument with its own text. Use it for a short label, such as a code that people know, when the full name helps.

```php
Item::make(label: 'PS-01', tooltip: 'Permohonan Permit Binaan Sementara', route: 'permits.temporary'),
```

The tooltip shows in these places:

- In the open sidebar, a hover or keyboard focus always shows the tooltip, also when the label fits or wraps. This applies to items, children, disabled items, and the headings of parents.
- In the collapsed sidebar, the tooltip of an item shows the tooltip text instead of the label. A parent opens its flyout menu, and the heading of that menu shows the tooltip text. The flyout button keeps the label as its name for screen readers. A child in the flyout menu shows its tooltip on hover.
- In the top bar, a hover or keyboard focus shows the tooltip of an item, a dropdown parent, and a menu item.
- The heading of a submenu shows its tooltip only on a hover over its label, not over its icon or chevron. Keyboard focus does not show it, so keyboard and screen reader users do not get it.

The tooltip of a top bar item and of a dropdown parent shows below it. A menu item shows its tooltip at its right, outside the menu. A submenu heading shows its tooltip above the heading, so the tooltip does not cover the submenu. While it shows, it covers the item above the heading.

A label that has a tooltip and is also cut shows only the tooltip text, not the full label. So put the words that people need into the tooltip.

A touch screen has no hover, so people on a phone do not see the tooltip. If they need the full text, use a longer label and turn on `system.navigation.wrap_labels`.

An item without a tooltip shows no tooltip of its own, as before. An empty text counts as no tooltip.

### Flux Internals of a Parent

In the sidebar, `resources/views/partials/navigation/sidebar/parent.blade.php` draws a parent, not the Flux sidebar group. It is a copy of parts of `vendor/livewire/flux/stubs/resources/views/flux/sidebar/group.blade.php`, with a badge added:

- The expandable heading with an icon, and the expandable heading without an icon.
- The flyout dropdown that the collapsed sidebar shows for a parent with an icon.
- The classes and the `data-flux-sidebar-group` and `data-flux-sidebar-group-dropdown` attributes.

The copy differs from Flux in one more place: the flyout button has an `aria-label` with the label. In the collapsed sidebar, the button shows only the icon, so without the label it has no name for screen readers.

The partial also uses these parts of Flux:

- `ui-disclosure` puts `data-open` on its button while it is open. The total badge hides by the named group of that button.
- The partial prints `open` on `ui-disclosure`, and `data-open` on its button and its panel, when a child is the current page. So an open parent never shows its total before the script starts.
- `ui-dropdown` puts `data-open` on its trigger. The flyout button and the top bar dropdown use it.

The tooltip of a long label uses these parts of Flux:

- `ui-tooltip` takes its first child as the trigger and its last child as the tooltip. It opens the tooltip as a popover on hover and on keyboard focus.
- The tooltip is the element with `data-flux-tooltip-content`. The Flux sidebar item hides it with two classes:
  - `not-in-data-flux-sidebar-collapsed-desktop:hidden` hides it outside the collapsed sidebar.
  - `in-data-flux-sidebar-group-dropdown:hidden` hides it in the flyout menu of the collapsed sidebar.
- The kit rule shows the tooltip of a cut label in both places. So a cut label in the flyout menu now shows its tooltip too.
- `resources/js/components/cut-labels.js` puts `data-label-cut` on the `ui-tooltip` of a cut label. A rule in `resources/css/app.css` then shows the open tooltip, and only while it is open.

The tooltip of an item with a `tooltip` argument uses these parts of Flux too:

- The Flux sidebar item has a tooltip prop. Its text replaces the label in the tooltip. The kit passes the tooltip text to it.
- The kit puts `data-navigation-tooltip` on the trigger of such an item or heading. The tooltip is the next element after the trigger. A rule in `resources/css/app.css` shows that open tooltip, in the open sidebar and in the flyout menu.
- `ui-tooltip` puts the tooltip text in the `aria-describedby` of its trigger. So a screen reader reads the label as the name and the tooltip text as the description.

In the top bar, `resources/views/partials/navigation/topbar/tooltip.blade.php` puts a part in a Flux tooltip. The part is an item, a dropdown trigger, a menu item, or the label of a submenu heading. The tooltip element has the `contents` class, so the bar and the menu keep their layout. The parts below make this work:

- `ui-dropdown` takes its first button as the trigger and its last child as the menu. The tooltip around the trigger changes neither of them.
- A click, or the move of the focus into the menu, closes the tooltip of the trigger. While the menu is open, Flux turns off pointer events on the rest of the page. So the tooltip stays closed until the menu closes.
- `ui-menu` finds its items at any depth. So the arrow keys still move through a menu item in a tooltip.
- Flux aligns the labels of a menu by `data-flux-menu-item-has-icon` on its direct children. So the tooltip of a menu item with an icon gets that attribute too.
- A Flux submenu finds its heading only as a direct child of `ui-submenu`. So the tooltip of a submenu heading sits inside the heading, around its label.
- The `gap` attribute of `ui-tooltip` sets the space between the trigger and the tooltip. The tooltip of a menu item and of a submenu heading uses 10 pixels, so it does not cover the menu or the submenu.

The heading button of a parent sits in a `ui-tooltip`, and its label has `data-navigation-label`. Flux has neither, so this is a second difference from Flux. `ui-disclosure` takes its first button as the heading and its last child as the panel, so the wrapper does not change it. The test that compares a parent with the Flux group removes the wrapper and the attribute first.

A parent with a tooltip differs from Flux in a third place. Its heading button has `data-navigation-tooltip`, and its tooltip and the heading of its flyout menu show the tooltip text. A parent without a tooltip has none of this, so the test compares a parent without a tooltip.

Flux gives the trigger of a tooltip an `aria-describedby` that points to the tooltip. So a screen reader can read the label as the name and again as the description. Flux does the same for each sidebar item, so the kit keeps it.

A Flux update does not change the copy. After you upgrade Flux, compare the Flux file with the partial, and copy each change in the markup or the classes.

In the top bar, the total of a dropdown gets its class and `data-navigation-total` through the `badge:` attributes of the Flux navbar item. Flux also prints these attributes on the trigger button, because it renders the button before it takes them out for the badge.

### After You Pull the Badges

The kit changes files that an app often has its own copy of. After you pull, do these steps:

1. Merge your copies of the views in `resources/views/partials/navigation`. The kit adds these views:
   - `resources/views/partials/navigation/sidebar/parent.blade.php`
   - `resources/views/partials/navigation/icon.blade.php`
   - `resources/views/partials/navigation/topbar/badge.blade.php`
2. Keep your calls of `Item::make()`. The new arguments come last and are optional, so no call must change.
3. Check the menus of your top bar. A number badge in a dropdown or a submenu now shows as small gray text at the right end. Before, it showed as plain text right after the label.
4. Check your parents in the sidebar and the top bar. Two things change without a change in your code:
   - A closed parent without its own badge now shows the total of the number badges of its children.
   - A parent with its own badge now shows it. Before, the kit did not show the badge of a parent.

### After You Pull the Long Labels

The kit changes more files that an app often has its own copy of. After you pull, do these steps:

1. Merge your copies of `resources/views/partials/navigation/sidebar/item.blade.php` and `resources/views/partials/navigation/sidebar/parent.blade.php`.
2. Merge your copy of `resources/js/app.js`. It imports the default function of `resources/js/components/cut-labels.js` and calls it once in `start()`.
3. Merge your copy of `resources/css/app.css`. It has one new rule for `ui-tooltip[data-label-cut]` and for the tooltip after a trigger with `data-navigation-tooltip`.
4. To let labels wrap, add `'wrap_labels' => true` to the navigation array of your `config/system.php`. Without the key, labels are cut and show a tooltip.
5. Merge your copies of `resources/views/partials/navigation/topbar/item.blade.php` and `resources/views/partials/navigation/topbar/menu-item.blade.php`. The kit adds `resources/views/partials/navigation/topbar/tooltip.blade.php`, which both use.
6. Keep your calls of `Item::make()`. The new `tooltip` argument comes last and is optional, so no call must change.

## Horizon

The Horizon dashboard is at `/system/horizon`. Set `HORIZON_PATH` to move it. Horizon registers its own routes, so the middleware of the system area does not apply to them. Horizon checks `system.horizon.view` itself, except in the local environment, where everyone can open it.

The system sidebar links to Horizon for users with `system.horizon.view`. The link loads the whole page, without `wire:navigate`, because Horizon is not a Livewire page.

## API Routes

API clients call the routes in `routes/api.php` with an API token. Write each route inside the `v1` group of the file. With the prefix from `bootstrap/app.php`, the route gets the URL prefix `/api/v1` and the name prefix `api.v1.`:

```php
// routes/api.php
Route::get('orders', ListOrdersController::class)->name('orders.index')->middleware('scope:orders.read');

// URL: /api/v1/orders
// Name: api.v1.orders.index
```

These routes do not get the `web` group, so they have no session and no CSRF check. `auth()->user()` returns the `ApiClient` of the API token. Check a scope with the `scope` middleware, not with `can` or a policy. Put the test of a controller at its path under `tests/Feature/`, for example in `tests/Feature/Http/Controllers/Api/V1/`. See [API](api.md).

## Rules

- **Give each URL one route.** Without the route cache, the last route for a URL wins. With the route cache, the first one wins, and `php artisan optimize` turns the cache on. So a second route for the same URL can work in development and fail in production.
- **In the internal and system areas, write the full path of a redirect target.** The group adds its URL prefix to the route, but not to the target. So in `routes/internal.php`, write a redirect to the settings page as `Route::redirect('options', '/internal/settings')`. Start the target with `/`, because the browser reads a target without `/` relative to the current URL.
- **Get the current area from `Area::current()`.** Do not use `request()->routeIs()` to find the area. A Livewire update request has the route of Livewire, not the route of the page. So during the update that a Save button sends, `request()->routeIs('internal.*')` is false. `Area::current()` finds the route of the page in both cases. Use `$area->route('settings')` to get the name of a route in that area.
