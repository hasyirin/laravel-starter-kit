# Each Sign-in Step Goes to the Home Page of the Highest Area

Each area has one home page. `Area::homeRoute()` gives its route: `home` for the guest area, `internal.dashboard` for the internal area, `system.dashboard` for the system area, and the route in `system.app_home_route` for the app area. An app changes only the home page of the app area, in that one config value, and the kit code and the kit tests follow it. After each sign-in step, the kit sends the user to the home page of the highest area that the user can open, through `LoginResponse::home()`. The steps are sign-in, registration, email verification, phone verification, and password confirmation. The `guest` middleware and the link on the welcome page use the same rule. A page that the user wanted to open before the step still comes first. The kit binds its own Fortify responses for these steps, so Fortify does not use `fortify.home`.

## Considered Options

- **Keep `fortify.home` as the path of the app home page**: rejected. The app would name its home page in two places, and a rename would leave one of them wrong.
- **Write `fortify.home` from the route name after the app boots**: rejected. A wrong route name would stop every request and every artisan command, `composer install` included, so the developer could not use artisan to find the cause.
- **Write `fortify.home` on each web request**: rejected. A wrong route name would still stop every web request. The Fortify steps would also send staff and system administrators to the app home page, unlike sign-in.
- **One config value for the home page of each area**: rejected. No app needs to move the internal or the system dashboard. The guest home page is the welcome page.

## Consequences

- `home` in `config/fortify.php` is `/`, and no kit flow uses it. A change there does nothing.
- A wrong route name in `system.app_home_route` throws only where the kit uses the route: in a link, a redirect, or a test.
- Staff and system administrators who verify their email or phone number, confirm their password, or open a guest page while signed in now go to their own dashboard, not to the app home page.
- A test that checks a link or a redirect to a home page gets the route from `Area::homeRoute()` or `LoginResponse::home()`. A test that needs only a route of the app area uses `settings`. Only the tests of the dashboard page name `dashboard`.
