---
paths:
  - 'tests/**'
---

# Tests

## Place tests by code path or by page
Put a test for code in `app/` at the matching path under `tests/Feature/`, for example `tests/Feature/Domain/Shared/Organization/Models/OwnerTest.php`. Put page-flow tests under `tests/Feature/Pages/`, for example `tests/Feature/Pages/Auth/`. Put a test that needs JavaScript in a real browser under `tests/Browser/`, for example `tests/Browser/TabsTest.php` for the tab bar. Test the server side in `tests/Feature/` first, and add a browser test only for behavior that runs in the browser. Put a test for a Blade component in `resources/views/components` under `tests/Feature/Views/Components/`. For example, put the test for `<x-input>` in `InputTest.php`, and the test for `<x-input.number>` in `Input/NumberTest.php`.

## Test shared code that apps build on through fixture classes
Test a shared base class, trait, or enum concern that apps use in their own code through fixture classes in `tests/Fixtures/<Kind>/` (namespace `Tests\Fixtures`). A fixture then proves the contract that apps rely on. Test code that only kit classes use through the tests of those classes. For a fixture model, create its table in `beforeEach()` and give it a morph alias with `Relation::morphMap()`. Give each table that a test creates a name that starts with `fixture_`, for example `fixture_tickets`. An app can have its own table with the plain name, and the test then breaks.

## Use helpers instead of facades
Call the `auth()`, `config()`, `cache()`, `context()`, and `logger()` helpers instead of their facades. Use a facade only when no helper covers the call, such as `Gate::before()` or `Log::spy()`.

## Open the signed-in page through `signedInPage()`
When a test needs only a page for a signed-in user, open `signedInPage()` from `tests/Pest.php`. When a test checks a link or a redirect to a home page, get the route from `Area::homeRoute()`, or the URL from `LoginResponse::home()`. When a test needs only a route of the app area, name another route of the app area, such as `settings`. Name the `dashboard` route only in `tests/Feature/Pages/DashboardTest.php`. An app that renames or removes the `dashboard` route changes `system.app_home_route`. `DashboardTest.php` then skips. `signedInPage()` opens the home page of the app area. That page must use the app layout, which has the `layouts.app.navigation` component. It must use the `verified` and `phone.verified` middleware. It must open for a user without permissions. If the home page of an app does not meet these conditions, the app names another page in `signedInPage()`.

## Set the app config that a kit test depends on
An app pulls the kit tests and changes values in `config/system.php` and `config/cors.php`. A test of kit behavior sets each of these values that it depends on, with `config()` in the test. If most tests in the file depend on the value, set it in `beforeEach()`. A test that checks the config of the app reads the value and sets nothing. `phpunit.xml` sets the values that come from the environment, such as `APP_LOCALE`. Put a new value in `phpunit.xml` also in `phpunit.pgsql.xml`. An app also edits seeders. If a test of other code needs seeded rows, seed a fixture seeder from `tests/Fixtures/Seeders/`, such as `SystemAdminRoleSeeder`. A test of a seeder proves its seeding rules through a fixture subclass with a fixed `data()`, such as `OwnerOrganizationSeeder`. One test seeds the real seeder and checks only the rows that the kit needs, such as the owner organization. An app can rename the system role and the bypass permission in config. So read these two names from config in each test, or set them before the seeding. Write any other permission of the kit as a plain string, such as `'internal.access'`. An app adds permissions, but it does not rename these.

## Sign in through the form with `signInThroughForm()`
When a test needs a session that the login form signed in, call `signInThroughForm()` from `tests/Pest.php`. It posts the field in `fortify.username`, and it completes the two-factor step when the user has two-factor authentication. A test of the login form or of the two-factor step posts the form itself.

## Name each test as a rule
A module doc can list the test names of the module as its rules. Write each name as one rule in plain words, for example `a system role cannot be deleted`.

## Run tests in parallel
Never run tests in a single process. Always pass `--parallel`, for example `php artisan test --compact --parallel tests/Feature/Pages`, also for a narrow set of tests and for the full suite.
