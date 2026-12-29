<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use ContaoIsotopePaytweakBundle\Security\KeyEncryption;

/**
 * Keys are stored encrypted, shown decrypted in the back end.
 */
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_public.load', method: 'decrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_private.load', method: 'decrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_public_dev.load', method: 'decrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_private_dev.load', method: 'decrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_public.save', method: 'encrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_private.save', method: 'encrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_public_dev.save', method: 'encrypt')]
#[AsCallback(table: 'tl_iso_payment', target: 'fields.paytweak_key_private_dev.save', method: 'encrypt')]
class PaytweakKeyListener
{
    public function __construct(private readonly KeyEncryption $encryption)
    {
    }

    public function decrypt(mixed $value): string
    {
        return $this->encryption->decrypt((string) $value);
    }

    public function encrypt(mixed $value): string
    {
        return $this->encryption->encrypt(trim((string) $value));
    }
}
