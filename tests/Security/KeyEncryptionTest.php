<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Tests\Security;

use ContaoIsotopePaytweakBundle\Security\KeyEncryption;
use PHPUnit\Framework\TestCase;

class KeyEncryptionTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $encryption = new KeyEncryption('secret');
        $encrypted = $encryption->encrypt('my-private-key');

        $this->assertStringStartsWith('ptw1:', $encrypted);
        $this->assertStringNotContainsString('my-private-key', $encrypted);
        $this->assertSame('my-private-key', $encryption->decrypt($encrypted));
    }

    public function testNonceIsRandom(): void
    {
        $encryption = new KeyEncryption('secret');

        $this->assertNotSame($encryption->encrypt('key'), $encryption->encrypt('key'));
    }

    public function testEmptyValue(): void
    {
        $encryption = new KeyEncryption('secret');

        $this->assertSame('', $encryption->encrypt(''));
        $this->assertSame('', $encryption->decrypt(''));
    }

    public function testOtherSecretCannotDecrypt(): void
    {
        $encrypted = (new KeyEncryption('secret'))->encrypt('key');

        $this->assertSame('', (new KeyEncryption('other'))->decrypt($encrypted));
    }

    public function testLegacyValueIsIgnored(): void
    {
        // v1 values (plenta/contao-encryption, Blowfish) have no prefix
        $this->assertSame('', (new KeyEncryption('secret'))->decrypt(base64_encode('blowfish-data')));
    }
}
