<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse as PasskeyConfirmationResponseContract;
use Symfony\Component\HttpFoundation\Response;

class PasskeyConfirmationResponse extends LoginResponse implements PasskeyConfirmationResponseContract
{
    public function toResponse($request): Response
    {
        if (! $request->wantsJson()) {
            return redirect()->intended($this->highestAreaUrl());
        }

        // Keep url.intended, because the identity confirmation form redirects there after the passkey check.
        $intended = session('url.intended');

        return new JsonResponse(['redirect' => is_string($intended) ? $intended : $this->highestAreaUrl()], 200);
    }
}
