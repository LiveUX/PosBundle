<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Security;

use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Exception\PosEncryptionException;
use LiveUX\PosBundle\Model\PosCredentials;
use LiveUX\PosBundle\Security\Aes256GcmEncryptor;
use LiveUX\PosBundle\Security\PosCredentialManager;
use PHPUnit\Framework\TestCase;

final class Aes256GcmEncryptorTest extends TestCase
{
    public function testEncryptAndDecryptRoundTrip(): void
    {
        $encryptor = new Aes256GcmEncryptor('cok-gizli-test-anahtari-2026');
        $plaintext = '{"merchantId":"123456","storeKey":"S1R-ANAHTAR"}';

        $cipher1 = $encryptor->encrypt($plaintext, 'pos_hesap:garanti');
        $cipher2 = $encryptor->encrypt($plaintext, 'pos_hesap:garanti');

        self::assertStringStartsWith('v1:', $cipher1);
        self::assertNotSame($cipher1, $cipher2, 'Her şifreleme rastgele IV üretmelidir.');
        self::assertSame($plaintext, $encryptor->decrypt($cipher1, 'pos_hesap:garanti'));
        self::assertSame($plaintext, $encryptor->decrypt($cipher2, 'pos_hesap:garanti'));
    }

    public function testDecryptFailsOnWrongAad(): void
    {
        $encryptor = new Aes256GcmEncryptor('cok-gizli-test-anahtari-2026');
        $cipher = $encryptor->encrypt('gizli-veri', 'pos_hesap:garanti');

        $this->expectException(PosEncryptionException::class);
        $encryptor->decrypt($cipher, 'pos_hesap:isbank');
    }

    public function testDecryptFailsOnTamperedCiphertext(): void
    {
        $encryptor = new Aes256GcmEncryptor('cok-gizli-test-anahtari-2026');
        $cipher = $encryptor->encrypt('gizli-veri', 'aad');
        $tampered = substr($cipher, 0, -4) . 'AAAA';

        $this->expectException(PosEncryptionException::class);
        $encryptor->decrypt($tampered, 'aad');
    }

    public function testShortKeyIsRejected(): void
    {
        $this->expectException(PosEncryptionException::class);
        new Aes256GcmEncryptor('kisa');
    }

    public function testCredentialManagerMergesWithoutOverwritingBlankSecrets(): void
    {
        $encryptor = new Aes256GcmEncryptor('cok-gizli-test-anahtari-2026');
        $manager = new PosCredentialManager($encryptor);

        $hesap = new PosHesap('garanti-bonus', 'Garanti Bonus', PosProvider::GARANTI_GVPS, PosEnvironment::TEST);
        $initial = new PosCredentials(
            merchantId: '7000679',
            terminalId: '30691297',
            username: 'PROVAUT',
            password: 'ilk-parola',
            storeKey: 'ilk-store-key',
        );

        $hesap->setKimlikBilgileriSifreli($manager->encryptForAccount($hesap, $initial));

        // Yalnızca parola güncelleniyor; diğer boş alanlar korunmalı
        $updated = new PosCredentials(password: 'yeni-parola');
        $hesap->setKimlikBilgileriSifreli($manager->mergeAndEncrypt($hesap, $updated));

        $decrypted = $manager->decryptForAccount($hesap);
        self::assertSame('7000679', $decrypted->merchantId);
        self::assertSame('30691297', $decrypted->terminalId);
        self::assertSame('PROVAUT', $decrypted->username);
        self::assertSame('yeni-parola', $decrypted->password);
        self::assertSame('ilk-store-key', $decrypted->storeKey);
    }
}
