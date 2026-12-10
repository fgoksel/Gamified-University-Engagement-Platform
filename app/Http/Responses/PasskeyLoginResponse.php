<?php

namespace App\Http\Responses;

use App\Services\Powers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a sign-in with a passkey lands (Sprint 5, U28): the same places as a sign-in with the
 * password (LoginController::store). The system admin goes to the admin panel, someone with a
 * temporary password to the password change, everyone else to the page they wanted or Home.
 */
class PasskeyLoginResponse implements PasskeyLoginResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $user = $request->user();

        $target = match (true) {
            app(Powers::class)->isSystemAdmin($user) => url('/admin'),
            (bool) $user->must_change_password => route('password.change'),
            default => redirect()->intended(route('home'))->getTargetUrl(),
        };

        return $request->wantsJson() ? new JsonResponse(['redirect' => $target]) : redirect()->to($target);
    }
}
