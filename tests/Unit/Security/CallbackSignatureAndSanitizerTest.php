<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Security;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Security\Aes256GcmEncryptor;
use LiveUX\PosBundle\Security\CallbackSignatureService;
use LiveUX\PosBundle\Security\CardMasker;
use LiveUX\PosBundle\Security\EphemeralCardVault;
use LiveUX\PosBundle\Security\RedactingPsrLogger;
use LiveUX\PosBundle\Security\SensitiveDataSanitizer;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CallbackSignatureAndSanitizerTest extends TestCase
{
    public function testCallbackSignatureVerifiesContextAndRejectsTampering(): void
    {
        $signer = new CallbackSignatureService('imza-gizli-anahtar-2026');
        $sig = $signer->sign('0193a1a0-0000-7000-8000-000000000001', 'SIP-100', 149900, Currency::TRY);

        self::assertTrue($signer->verify($sig, '0193a1a0-0000-7000-8000-000000000001', 'SIP-100', 149900, Currency::TRY));
        self::assertFalse($signer->verify($sig, '0193a1a0-0000-7000-8000-000000000001', 'SIP-100', 149901, Currency::TRY));
        self::assertFalse($signer->verify($sig, '0193a1a0-0000-7000-8000-000000000001', 'SIP-100', 149900, Currency::USD));
        self::assertFalse($signer->verify('gecersiz-imza', '0193a1a0-0000-7000-8000-000000000001', 'SIP-100', 149900, Currency::TRY));
    }

    public function testOdemeDenemeRejectsUnmaskedCardNumber(): void
    {
        $deneme = new OdemeDeneme(
            siparisReferansi: 'SIP-1',
            posHesapKodu: 'mock',
            saglayici: PosProvider::MOCK,
            paraBirimi: Currency::TRY,
            bazTutarKurus: 10000,
            toplamTutarKurus: 10000,
            bankaSiparisNo: 'SIP1-ABCD',
            callbackImza: str_repeat('a', 64),
            sonGecerlilikTarihi: new \DateTimeImmutable('+15 minutes'),
        );

        $deneme->setMaskeliKartNo(CardMasker::mask('4543601111111119'));
        self::assertSame('454360******1119', $deneme->getMaskeliKartNo());

        $this->expectException(PosSecurityException::class);
        $deneme->setMaskeliKartNo('4543601111111119');
    }

    public function testSanitizerAndRedactingLoggerNeverLeakPanCvvOrSecrets(): void
    {
        $raw = [
            'Pan' => '4543601111111119',
            'Cvv' => '789',
            'StoreKey' => 'COK-GIZLI-STORE-KEY',
            'nested' => [
                'Password' => 'super-gizli',
                'xml' => '<Request><Pan>4543601111111119</Pan><Cvv2>789</Cvv2></Request>',
            ],
        ];

        $sanitized = SensitiveDataSanitizer::sanitizeArray($raw);
        self::assertSame('454360******1119', $sanitized['Pan']);
        self::assertSame('[GİZLİ]', $sanitized['Cvv']);
        self::assertSame('[GİZLİ]', $sanitized['StoreKey']);
        self::assertIsArray($sanitized['nested']);
        self::assertSame('[GİZLİ]', $sanitized['nested']['Password']);
        self::assertIsString($sanitized['nested']['xml']);
        self::assertStringNotContainsString('4543601111111119', $sanitized['nested']['xml']);
        self::assertStringNotContainsString('789', $sanitized['nested']['xml']);

        $captured = [];
        $spyLogger = new class($captured) extends AbstractLogger {
            /** @param list<array{message: string, context: array<mixed>}> $captured */
            public function __construct(private array &$captured)
            {
            }

            /** @param array<mixed> $context */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->captured[] = ['message' => (string) $message, 'context' => $context];
            }
        };

        $redacting = new RedactingPsrLogger($spyLogger);
        $redacting->debug('Kart 4543601111111119 ile deneme', ['cvv' => '456', 'storeKey' => 'SECRET']);

        self::assertCount(1, $captured);
        self::assertStringNotContainsString('4543601111111119', $captured[0]['message']);
        self::assertStringContainsString('454360******1119', $captured[0]['message']);
        self::assertSame('[GİZLİ]', $captured[0]['context']['cvv']);
        self::assertSame('[GİZLİ]', $captured[0]['context']['storeKey']);
    }

    public function testEphemeralCardVaultIsSingleUseAndEncrypted(): void
    {
        $cache = new ArrayAdapter();
        $encryptor = new Aes256GcmEncryptor('ucucu-kasa-anahtari-2026');
        $vault = new EphemeralCardVault($cache, $encryptor, 180);

        $card = new CardInput('4543601111111119', '12', '2030', '123', 'Ali Veli');
        $vault->store('deneme-uuid-1', $card);

        $firstRead = $vault->consume('deneme-uuid-1');
        self::assertInstanceOf(CardInput::class, $firstRead);
        self::assertSame('4543601111111119', $firstRead->number);
        self::assertSame('123', $firstRead->cvv);

        // Tek kullanımlık olmalı: ikinci okuma null dönmeli
        self::assertNull($vault->consume('deneme-uuid-1'));
    }
}
