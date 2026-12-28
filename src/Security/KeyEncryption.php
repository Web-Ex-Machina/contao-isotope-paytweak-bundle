<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts the Paytweak keys stored in the database (libsodium secretbox).
 *
 * The key is derived from kernel.secret: changing the secret means typing the keys again.
 */
class KeyEncryption
{
    private const PREFIX = 'ptw1:';

    private readonly string $key;

    public function __construct(#[Autowire('%kernel.secret%')] string $secret)
    {
        $this->key = sodium_crypto_generichash('contao-isotope-paytweak'.$secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function encrypt(string $value): string
    {
        if ('' === $value) {
            return '';
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($value, $nonce, $this->key));
    }

    /**
     * Returns an empty string if the value cannot be decrypted (e.g. v1 Blowfish value).
     */
    public function decrypt(string $value): string
    {
        if (!str_starts_with($value, self::PREFIX)) {
            return '';
        }

        $raw = base64_decode(substr($value, \strlen(self::PREFIX)), true);

        if (false === $raw || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }

        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );

        return false === $plain ? '' : $plain;
    }
}
