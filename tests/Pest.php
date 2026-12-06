<?php

declare(strict_types=1);

use App\Domain\Shared\Api\Models\ApiClient;
use App\Domain\Shared\Api\Models\ApiToken;
use App\Domain\Shared\Api\Support\ApiTokenFormat;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Domain\User\Support\SmsPasswordResetLock;
use App\Http\Enums\Area;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->beforeEach(function (): void {
    app()->detectEnvironment(fn (): string => 'local');
})->in('Browser');

pest()->tia()->watch([
    'resources/css/letter.css' => 'tests/Feature/Views/Components/Letter',
    'resources/fonts/letter/**' => 'tests/Feature/Views/Components/Letter',
])->watch([
    'resources/css/letter.css' => 'tests/Feature/Domain/Shared/Letter/Actions',
    'resources/fonts/letter/**' => 'tests/Feature/Domain/Shared/Letter/Actions',
])->watch([
    'tests/Fixtures/Word/**' => 'tests/Feature/Domain/Shared/Word',
    'tests/Fixtures/Files/pixel.png' => 'tests/Feature/Domain/Shared/Word',
])->watch([
    'tests/Fixtures/Files/pixel.png' => 'tests/Feature/Domain/Shared/Letter',
    'tests/Fixtures/Word/**' => 'tests/Feature/Domain/Shared/Letter/WordLetterTemplatesTest.php',
    'resources/templates/**' => 'tests/Feature/Domain/Shared/Letter/WordLetterTemplatesTest.php',
]);

/**
 * The page that a kit test opens when it needs only a page for a signed-in user.
 * It is the home page of the app area, the route in `system.app_home_route`.
 * The page must use the app layout, which has the `layouts.app.navigation` component.
 * It must use the `verified` and `phone.verified` middleware.
 * It must open for a user without permissions.
 * An app whose home page does not meet these names another page here.
 */
function signedInPage(bool $absolute = true): string
{
    return route(Area::App->homeRoute(), absolute: $absolute);
}

/**
 * Signs the user in through the login form, as a kit test does when it needs a session from the form.
 * The form gets the field that `fortify.username` names, so an app can sign in with a field other than the email address.
 * If the form redirects to the two-factor challenge, the function also passes the challenge with a recovery code.
 * It reads the code from a fresh copy of the user, so the model of the caller stays as it is.
 * The function first forgets the users that the guards keep in memory between test requests.
 * So a user that the test signed in before, such as with `actingAs()`, does not stop the form, and only the session counts.
 * The function returns the last response.
 */
function signInThroughForm(User $user, string $password = 'password'): TestResponse
{
    auth()->forgetGuards();

    $username = config()->string('fortify.username');
    $response = test()->post(route('login.store'), [$username => $user->getAttribute($username), 'password' => $password]);

    if (! $response->isRedirect(route('two-factor.login'))) {
        return $response;
    }

    return test()->post(route('two-factor.login.store'), ['recovery_code' => $user->fresh()?->recoveryCodes()[0]]);
}

/**
 * @param  string|array<int, string>  ...$permissions
 */
function grantPermissions(User $user, string|array ...$permissions): void
{
    $profile = $user->profile;

    giveProfile(
        $user,
        roles: collect($profile?->getRoleNames()),
        permissions: collect($profile?->permissions)->pluck('name')->merge(collect($permissions)->flatten()),
    );
}

/**
 * @param  string|array<int, string>  ...$permissions
 */
function revokePermissions(User $user, string|array ...$permissions): void
{
    $profile = $user->profile;

    giveProfile(
        $user,
        roles: collect($profile?->getRoleNames()),
        permissions: collect($profile?->permissions)->pluck('name')->diff(collect($permissions)->flatten()),
    );
}

/**
 * @param  Role|string|array<int, Role|string>  ...$roles
 */
function grantRoles(User $user, Role|string|array ...$roles): void
{
    $profile = $user->profile;
    $names = collect($roles)->flatten()->map(fn (Role|string $role): string => $role instanceof Role ? $role->name : $role);

    giveProfile(
        $user,
        roles: collect($profile?->getRoleNames())->merge($names),
        permissions: collect($profile?->permissions)->pluck('name'),
    );
}

/**
 * @param  Collection<int, string>  $roles
 * @param  Collection<int, string>  $permissions
 */
function giveProfile(User $user, Collection $roles, Collection $permissions): void
{
    Profile::factory()
        ->for($user)
        ->state($user->profile?->only(['organization_id', 'branch_id', 'department_id', 'position_id']) ?? [])
        ->withRoles(...$roles->unique()->values()->all())
        ->withPermissions(...$permissions->unique()->values()->all())
        ->create();

    $user->unsetRelation('profile');
}

/**
 * @param  array<int, mixed>  $params
 * @param  array<string, mixed>  $updates
 */
function callLivewireAction(TestResponse $page, string $component, string $method, array $params = [], array $updates = []): TestResponse
{
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);

    $snapshot = collect($matches[1])
        ->map(fn (string $snapshot): string => html_entity_decode($snapshot))
        ->first(fn (string $snapshot): bool => data_get(json_decode($snapshot, true), 'memo.name') === $component);

    $payload = json_encode(['components' => [['snapshot' => $snapshot, 'updates' => $updates, 'calls' => [['method' => $method, 'params' => $params, 'metadata' => []]]]]]);

    return test()->call('POST', resolve('livewire')->getUpdateUri(), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => '*/*', 'HTTP_X_LIVEWIRE' => '1'], content: $payload);
}

/**
 * @param  array<string, mixed>  $updates
 */
function sendLivewireUpdate(Testable $component, array $updates): TestResponse
{
    $payload = json_encode(['components' => [['snapshot' => json_encode($component->snapshot), 'updates' => $updates, 'calls' => []]]]);

    return test()->call('POST', resolve('livewire')->getUpdateUri(), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => '*/*', 'HTTP_X_LIVEWIRE' => '1'], content: $payload);
}

/**
 * The browser plugin starts a script again when the script runs for more than 1 second, and the first run goes on.
 * Each call of this function gives its script a key, and each run with that key waits for the first run.
 * So an action in the script, such as a click, happens only once.
 */
function browserScript(string $body): string
{
    static $calls = 0;

    $key = ++$calls;
    $helpers = <<<'SCRIPT'
        const tick = () => new Promise((resolve) => setTimeout(resolve, 50));
        const until = async (check) => {
            for (let attempt = 0; attempt < 100; attempt++) {
                if (check()) {
                    return true;
                }

                await new Promise((resolve) => setTimeout(resolve, 100));
            }

            return false;
        };
        const fieldElement = (model) => document.querySelector(`[data-input-model="${model}"], [name="${model}"], [wire\\:model="${model}"]`);
        const control = (model) => fieldElement(model).closest('[data-flux-field]').querySelector('[data-input-control]');
        const wire = (element) => Livewire.find(element.closest('[wire\\:id]').getAttribute('wire:id'));
        const property = (model) => wire(fieldElement(model)).$get(model);
        const setProperty = async (model, value) => {
            await wire(fieldElement(model)).$set(model, value);
            await tick();
        };
        SCRIPT;

    $run = "(async () => {\n{$helpers}\n{$body}\n})()";

    return "async () => {\n    window.browserScriptRuns ??= {};\n\n    return (window.browserScriptRuns[{$key}] ??= {$run});\n}";
}

function wrongSmsCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

function lockSmsPasswordReset(string $phone): void
{
    foreach (range(1, 10) as $try) {
        SmsPasswordResetLock::countWrongCode($phone);
    }
}

/**
 * @param  array<string, mixed>  $state
 */
function createApiToken(?ApiClient $apiClient = null, array $state = []): string
{
    $token = ApiTokenFormat::generate();

    ApiToken::factory()
        ->for($apiClient ?? ApiClient::factory()->anyIpAddress())
        ->withPlainToken($token)
        ->create($state);

    return $token;
}
