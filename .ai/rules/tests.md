---
paths:
  - 'tests/**'
---

# Tests

## Place tests by code path or by page
Put a test for code in `app/` at the matching path under `tests/Feature/`, for example `tests/Feature/Domain/Shared/Organization/Models/OwnerTest.php`. Put page-flow tests under `tests/Feature/Pages/`, for example `tests/Feature/Pages/Auth/`. Put a test that needs JavaScript in a real browser under `tests/Browser/`, for example `tests/Browser/TabsTest.php` for the tab bar. Test the server side in `tests/Feature/` first, and add a browser test only for behavior that runs in the browser. Put a test for a Blade component in `resources/views/components` under `tests/Feature/Views/Components/`. For example, put the test for `<x-input>` in `InputTest.php`, and the test for `<x-input.number>` in `Input/NumberTest.php`.

## Test shared code that apps build on through fixture classes
Test a shared base class, trait, or enum concern that apps use in their own code through fixture classes in `tests/Fixtures/<Kind>/` (namespace `Tests\Fixtures`). A fixture then proves the contract that apps rely on. Test code that only kit classes use through the tests of those classes. For a fixture model, create its table in `beforeEach()` and give it a morph alias with `Relation::morphMap()`.

## Use helpers instead of facades
Call the `auth()`, `config()`, `cache()`, `context()`, and `logger()` helpers instead of their facades. Use a facade only when no helper covers the call, such as `Gate::before()` or `Log::spy()`.

## Open the signed-in page through `signedInPage()`
When a test needs only a page for a signed-in user, open `signedInPage()` from `tests/Pest.php`, not `route('dashboard')`. When a test checks the dashboard, a link to it, or a redirect to it, name the `dashboard` route. A dataset can also name the `dashboard` route as a route of the app area. If an app renames or removes the `dashboard` route, it names its own page in `signedInPage()`. It then changes the tests that still name the `dashboard` route. The page of `signedInPage()` must use the app layout, which has the `layouts.app.navigation` component. It must use the `verified` and `phone.verified` middleware. It must open for a user without permissions.

## Name each test as a rule
A module doc can list the test names of the module as its rules. Write each name as one rule in plain words, for example `a system role cannot be deleted`.

## Run tests in parallel
Never run tests in a single process. Always pass `--parallel`, for example `php artisan test --compact --parallel tests/Feature/Pages`, also for a narrow set of tests and for the full suite.
