<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Models\User;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified as LaravelEnsureEmailIsVerified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified extends LaravelEnsureEmailIsVerified
{
    /**
     * @param  Request  $request
     * @param  Closure(Request): (Response|null)  $next
     * @param  string|null  $redirectToRoute
     * @return Response|null Any response of the next middleware, also a JSON or file response.
     */
    public function handle($request, Closure $next, $redirectToRoute = null): ?Response
    {
        if (self::allows($request->user())) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }

    public static function allows(?Authenticatable $user): bool
    {
        if (! Feature::EmailVerification->enabled()) {
            return true;
        }

        if ($user instanceof User && $user->checkPermissionTo(config()->string('system.permissions.bypass-authorization'))) {
            return true;
        }

        return $user instanceof Authenticatable && (! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail());
    }
}
