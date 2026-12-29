<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Paytweak;

/**
 * Paytweak key pair and environment.
 */
final class Credentials
{
    public function __construct(
        public readonly string $publicKey,
        public readonly string $privateKey,
        public readonly bool $dev,
    ) {
    }

    public function getApiUrl(): string
    {
        return $this->dev ? 'https://api.paytweak.dev/v1/' : 'https://api.paytweak.com/v1/';
    }

    public function isComplete(): bool
    {
        return '' !== $this->publicKey && '' !== $this->privateKey;
    }
}
