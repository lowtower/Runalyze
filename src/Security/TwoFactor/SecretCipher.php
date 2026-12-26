<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts authenticator secrets so that a copy of the database is not sufficient to create codes.
 */
final readonly class SecretCipher
{
    private const string KEY_PURPOSE = 'runalyze.two_factor_secret';

    private string $key;

    public function __construct(
        #[Autowire(param: 'app.secret')]
        #[SensitiveParameter]
        string $appSecret
    ) {
        $this->key = hash_hkdf('sha256', $appSecret, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, self::KEY_PURPOSE);
    }

    /**
     * @param int $accountId binds the result to this account
     */
    public function encrypt(#[SensitiveParameter] string $secret, int $accountId): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return base64_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($secret, (string) $accountId, $nonce, $this->key));
    }

    /**
     * @return ?string null if the value was encrypted for another account or with another application secret
     */
    public function decrypt(string $encryptedSecret, int $accountId): ?string
    {
        $decoded = base64_decode($encryptedSecret, true);
        if ($decoded === false || strlen($decoded) <= SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            return null;
        }

        $secret = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($decoded, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
            (string) $accountId,
            substr($decoded, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
            $this->key
        );

        return $secret === false ? null : $secret;
    }
}
