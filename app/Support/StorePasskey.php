<?php

namespace App\Support;

use Laravel\Passkeys\Actions\StorePasskey as PackageStorePasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\CredentialRecord;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredentialCreationOptions;

/**
 * Adding a passkey whose answer does not check out (made for another address, or for an old
 * challenge) is a refusal the Profile page explains, not a server error (Sprint 5, U28).
 * laravel/passkeys 0.3.0 lets the WebAuthn library's exception through here as a 500, while its
 * VerifyPasskey already turns the same exception into a refusal. Bound in AppServiceProvider.
 */
class StorePasskey extends PackageStorePasskey
{
    protected function validate(
        AuthenticatorAttestationResponse $response,
        PublicKeyCredentialCreationOptions $options
    ): CredentialRecord {
        try {
            return parent::validate($response, $options);
        } catch (WebauthnException) {
            throw InvalidPasskeyException::make(__('profile.passkeys.failed'));
        }
    }
}
