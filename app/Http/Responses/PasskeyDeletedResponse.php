<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Contracts\PasskeyDeletedResponse as PasskeyDeletedResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After removing a passkey in Profile (Sprint 5, U28): back to Profile with the usual message.
 */
class PasskeyDeletedResponse implements PasskeyDeletedResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? new JsonResponse(['status' => 'passkey-deleted'])
            : back()->with('success', __('profile.passkeys.deleted'));
    }
}
