<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

use OpenSSLAsymmetricKey;

class SoftwareAuthenticator
{
    protected OpenSSLAsymmetricKey $key;

    protected string $credentialId;

    protected ?string $userHandle = null;

    protected int $counter = 0;

    public function __construct()
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->credentialId = random_bytes(32);
    }

    public function register(array $options): array
    {
        $this->userHandle = $options['user']['id'] ?? null;

        $point = openssl_pkey_get_details($this->key)['ec'];

        // COSE key: {1: 2, 3: -7, -1: 1, -2: x, -3: y}
        $publicKey = "\xA5\x01\x02\x03\x26\x20\x01"
            ."\x21\x58\x20".str_pad($point['x'], 32, "\0", STR_PAD_LEFT)
            ."\x22\x58\x20".str_pad($point['y'], 32, "\0", STR_PAD_LEFT);

        $authData = $this->authenticatorData($options['rp']['id'], 0x45)
            .str_repeat("\0", 16)
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$publicKey;

        // CBOR map: {fmt: "none", attStmt: {}, authData: bytes}
        $attestationObject = "\xA3\x63fmt\x64none\x67attStmt\xA0\x68authData\x59".pack('n', strlen($authData)).$authData;

        return $this->credential([
            'clientDataJSON' => $this->encode($this->clientData('webauthn.create', $options['challenge'])),
            'attestationObject' => $this->encode($attestationObject),
            'transports' => ['internal'],
        ]);
    }

    public function authenticate(array $options): array
    {
        $clientData = $this->clientData('webauthn.get', $options['challenge']);
        $authData = $this->authenticatorData($options['rpId'], 0x05);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->credential([
            'clientDataJSON' => $this->encode($clientData),
            'authenticatorData' => $this->encode($authData),
            'signature' => $this->encode($signature),
            'userHandle' => $this->userHandle,
        ]);
    }

    protected function credential(array $response): array
    {
        return [
            'id' => $this->encode($this->credentialId),
            'rawId' => $this->encode($this->credentialId),
            'type' => 'public-key',
            'response' => $response,
            'clientExtensionResults' => [],
        ];
    }

    protected function authenticatorData(string $rpId, int $flags): string
    {
        return hash('sha256', $rpId, true).chr($flags).pack('N', ++$this->counter);
    }

    protected function clientData(string $type, string $challenge): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => 'https://localhost', 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    }

    protected function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
