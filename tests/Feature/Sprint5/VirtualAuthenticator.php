<?php

namespace Tests\Feature\Sprint5;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * A software passkey for the tests (Sprint 5, U28). It gives the answers a phone or laptop gives
 * when a passkey is created ("none" attestation, ES256 on P-256) and when it is used to log in, so
 * the tests run the package's real checks of the challenge, origin, relying party and signature.
 */
final class VirtualAuthenticator
{
    private OpenSSLAsymmetricKey $key;

    private string $credentialId;

    private string $userHandle = '';

    private int $counter = 0;

    public function __construct(private string $origin = 'http://localhost', private string $rpId = 'localhost')
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->key = $key ?: throw new RuntimeException('Could not make a P-256 key.');
        $this->credentialId = random_bytes(16);
    }

    /**
     * The answer to navigator.credentials.create() for the options the server sent.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function create(array $options): array
    {
        $this->userHandle = self::decode($options['user']['id']);
        $ec = openssl_pkey_get_details($this->key)['ec'];

        // The public key as a COSE map: kty EC2, alg ES256, crv P-256, x, y.
        $cose = "\xA5\x01\x02\x03\x26\x20\x01"
            ."\x21".self::bytes(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT))
            ."\x22".self::bytes(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));

        $authenticatorData = hash('sha256', $this->rpId, true)
            ."\x45" // user present, user verified, attested credential data
            .pack('N', $this->counter)
            .str_repeat("\0", 16) // AAGUID: an unknown authenticator
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$cose;

        // {"fmt": "none", "attStmt": {}, "authData": ...} in CBOR.
        $attestation = "\xA3\x63fmt\x64none\x67attStmt\xA0\x68authData".self::bytes($authenticatorData);

        return $this->credential([
            'clientDataJSON' => self::encode($this->clientData('webauthn.create', $options['challenge'])),
            'attestationObject' => self::encode($attestation),
            'transports' => ['internal'],
        ]);
    }

    /**
     * The answer to navigator.credentials.get() for the options the server sent.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function get(array $options): array
    {
        $this->counter++;
        $authenticatorData = hash('sha256', $this->rpId, true)."\x05".pack('N', $this->counter);
        $clientData = $this->clientData('webauthn.get', $options['challenge']);
        openssl_sign($authenticatorData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->credential([
            'clientDataJSON' => self::encode($clientData),
            'authenticatorData' => self::encode($authenticatorData),
            'signature' => self::encode($signature),
            'userHandle' => self::encode($this->userHandle),
        ]);
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function credential(array $response): array
    {
        return [
            'id' => self::encode($this->credentialId),
            'rawId' => self::encode($this->credentialId),
            'type' => 'public-key',
            'response' => $response,
            'clientExtensionResults' => [],
            'authenticatorAttachment' => 'platform',
        ];
    }

    private function clientData(string $type, string $challenge): string
    {
        return (string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    }

    /**
     * A CBOR byte string.
     */
    private static function bytes(string $value): string
    {
        $length = strlen($value);

        return match (true) {
            $length < 24 => chr(0x40 | $length),
            $length < 256 => "\x58".chr($length),
            default => "\x59".pack('n', $length),
        }.$value;
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }
}
