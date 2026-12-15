<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

use LiveUX\PosBundle\Contract\CredentialEncryptorInterface;
use LiveUX\PosBundle\Exception\PosEncryptionException;

/**
 * POS kimlik bilgilerini OpenSSL AES-256-GCM (AEAD) ile şifreler ve çözer.
 * Rastgele 12 bayt IV, 16 bayt kimlik doğrulama etiketi (tag) ve HKDF-SHA256 anahtar türetme kullanır.
 */
final readonly class Aes256GcmEncryptor implements CredentialEncryptorInterface
{
    private const string CIPHER = 'aes-256-gcm';
    private const string VERSION_PREFIX = 'v1:';
    private const int IV_LENGTH = 12;
    private const int TAG_LENGTH = 16;

    private string $derivedKey;

    public function __construct(
        #[\SensitiveParameter]
        string $masterKey,
        string $context = 'liveux-pos-credentials-aes256gcm-v1',
    ) {
        $trimmed = trim($masterKey);
        if (strlen($trimmed) < 16) {
            throw new PosEncryptionException('POS şifreleme anahtarı en az 16 karakter uzunluğunda olmalıdır.');
        }

        if (!in_array(self::CIPHER, openssl_get_cipher_methods(), true)) {
            throw new PosEncryptionException('Sunucuda OpenSSL AES-256-GCM algoritması etkin değil.');
        }

        $this->derivedKey = hash_hkdf('sha256', $trimmed, 32, $context);
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext, string $aad = ''): string
    {
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->derivedKey,
            \OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            self::TAG_LENGTH,
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new PosEncryptionException('POS kimlik verisi AES-256-GCM ile şifrelenemedi.');
        }

        return self::VERSION_PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    public function decrypt(string $ciphertext, string $aad = ''): string
    {
        if (!str_starts_with($ciphertext, self::VERSION_PREFIX)) {
            throw new PosEncryptionException('Desteklenmeyen veya bozuk şifreli veri biçimi.');
        }

        $encoded = substr($ciphertext, strlen(self::VERSION_PREFIX));
        $binary = base64_decode($encoded, true);
        if ($binary === false || strlen($binary) <= (self::IV_LENGTH + self::TAG_LENGTH)) {
            throw new PosEncryptionException('Şifreli POS verisi çözümlenemedi: veri uzunluğu geçersiz.');
        }

        $iv = substr($binary, 0, self::IV_LENGTH);
        $tag = substr($binary, self::IV_LENGTH, self::TAG_LENGTH);
        $rawCipher = substr($binary, self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $rawCipher,
            self::CIPHER,
            $this->derivedKey,
            \OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
        );

        if ($plaintext === false) {
            throw new PosEncryptionException('Şifreli POS kimlik verisi doğrulanamadı veya şifreleme anahtarı uyuşmuyor.');
        }

        return $plaintext;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [
            'cipher' => self::CIPHER,
            'derivedKey' => '[GİZLİ]',
        ];
    }
}
