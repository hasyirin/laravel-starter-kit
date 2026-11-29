<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Domain\User\Models\User;
use Laravel\Fortify\Http\Responses\RedirectAsIntended as BaseRedirectAsIntended;
use Symfony\Component\HttpFoundation\Response;

class RedirectAsIntended extends BaseRedirectAsIntended
{
    public function toResponse($request): Response
    {
        /** @var User $user */
        $user = auth()->user();

        return redirect()->intended(LoginResponse::home($user));
    }
}
