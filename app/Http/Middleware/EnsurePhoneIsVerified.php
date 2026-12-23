<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Contracts\Models\MustVerifyPhone;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePhoneIsVerified
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (self::allows($request->user())) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Your phone number is not verified.');

        return redirect()->guest(route('phone-verification.notice'));
    }

    public static function allows(?Authenticatable $user): bool
    {
        if (! Feature::PhoneVerification->enabled() || ! $user instanceof MustVerifyPhone || $user->hasVerifiedPhone()) {
            return true;
        }

        return $user->checkPermissionTo(config()->string('system.permissions.bypass-authorization'));
    }
}
