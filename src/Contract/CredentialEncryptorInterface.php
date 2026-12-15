<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Contract;

/**
 * POS kimlik bilgilerini ve geçici hassas taşıyıcıları AES-256 ile şifreleme sözleşmesi.
 */
interface CredentialEncryptorInterface
{
    public function encrypt(#[\SensitiveParameter] string $plaintext, string $aad = ''): string;

    public function decrypt(string $ciphertext, string $aad = ''): string;
}
