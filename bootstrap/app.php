<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Models\User;
use App\Http\Middleware\AddIpAddressAndUserAgentToAuditLog;
use App\Http\Middleware\AddTraceIdToContext;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsurePhoneIsVerified;
use App\Http\Middleware\EnsureTokenHasScope;
use App\Http\Middleware\LogApiCallBodies;
use App\Http\Middleware\RecordInboundApiCall;
use App\Http\Middleware\ResolveUserPreferences;
use App\Http\Middleware\TrackSession;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\ProblemDetails;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Console\Kernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\LazyCollection;

$domainFolders = function (string $name): Generator {
    $directories = [__DIR__.'/../app/Domain'];

    while ($directories !== []) {
        foreach (glob(array_pop($directories).'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (basename($directory) === $name) {
                yield $directory;
            } else {
                $directories[] = $directory;
            }
        }
    }
};

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // LazyCollection keeps the scan off cached requests and lets event:cache iterate the paths again.
    ->withEvents(discover: LazyCollection::make(function () use ($domainFolders): Generator {
        yield from $domainFolders('Listeners');
    }))
    ->withMiddleware(function (Middleware $middleware): void {
        // TrustProxies runs before ValidatePathEncoding, so the API log row of a path that is not valid UTF-8 has the caller's IP address.
        $middleware->prepend([AddTraceIdToContext::class, TrustProxies::class]);
        $middleware->append(AddIpAddressAndUserAgentToAuditLog::class);
        $middleware->append(RecordInboundApiCall::class);
        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
            'phone.verified' => EnsurePhoneIsVerified::class,
            'scope' => EnsureTokenHasScope::class,
            'log-bodies' => LogApiCallBodies::class,
        ]);
        $middleware->api(prepend: [AuthenticateApiClient::class, 'throttle:api-client']);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTokenHasScope::class);
        $middleware->web(append: [ResolveUserPreferences::class, TrackSession::class]);
        $middleware->authenticateSessions();
        $middleware->redirectUsersTo(function (Request $request): string {
            /** @var User $user */
            $user = $request->user();

            return LoginResponse::home($user);
        });
        // app.js writes these from the browser, so the app does not encrypt them.
        $middleware->encryptCookies(except: ['timezone', 'locale']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => str_starts_with($request->decodedPath(), 'api/') || $request->expectsJson(),
        );
        $exceptions->render(ProblemDetails::render(...));
    })->create();

// Fortify reads its features and options while it registers, so they must come from system.features before any provider runs.
$app->afterBootstrapping(LoadConfiguration::class, function (): void {
    Feature::syncFortify();
});

// Scanning only when the console kernel resolves keeps the scan off web requests that never run a command.
$app->afterResolving(ConsoleKernel::class, function (Kernel $kernel) use ($app, $domainFolders): void {
    $app->booted(fn (): Kernel => $kernel->addCommandPaths(iterator_to_array($domainFolders('Commands'), false)));
});

return $app;
