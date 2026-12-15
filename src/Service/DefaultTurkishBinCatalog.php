<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\BinProviderInterface;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Model\BinInfo;

/**
 * Türkiye bankaları ve kart aileleri için yerleşik çekirdek 6 ve 8 haneli BIN kataloğu.
 * Yerel veritabanı seed işlemi ve yedek BIN çözümlemesi için kullanılır.
 */
final class DefaultTurkishBinCatalog implements BinProviderInterface
{
    /**
     * @var array<int|string, array{bankCode: string, bankName: string, family: CardFamily, type: CardType, brand: CardBrand, commercial: bool}>
     */
    private const array ENTRIES = [
        // Garanti BBVA (Bonus - 0062)
        '428220' => ['bankCode' => '0062', 'bankName' => 'Garanti BBVA', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '42822010' => ['bankCode' => '0062', 'bankName' => 'Garanti BBVA', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => true],
        '554960' => ['bankCode' => '0062', 'bankName' => 'Garanti BBVA', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '514915' => ['bankCode' => '0062', 'bankName' => 'Garanti BBVA', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],
        '489455' => ['bankCode' => '0062', 'bankName' => 'Garanti BBVA', 'family' => CardFamily::BONUS, 'type' => CardType::DEBIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '979204' => ['bankCode' => '0062', 'bankName' => 'Garanti BBVA', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::TROY, 'commercial' => false],

        // Türkiye İş Bankası (Maximum - 0064)
        '454360' => ['bankCode' => '0064', 'bankName' => 'Türkiye İş Bankası', 'family' => CardFamily::MAXIMUM, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '45436010' => ['bankCode' => '0064', 'bankName' => 'Türkiye İş Bankası', 'family' => CardFamily::MAXIMUM, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => true],
        '540667' => ['bankCode' => '0064', 'bankName' => 'Türkiye İş Bankası', 'family' => CardFamily::MAXIMUM, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '553056' => ['bankCode' => '0064', 'bankName' => 'Türkiye İş Bankası', 'family' => CardFamily::MAXIMUM, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],
        '415565' => ['bankCode' => '0064', 'bankName' => 'Türkiye İş Bankası', 'family' => CardFamily::MAXIMUM, 'type' => CardType::DEBIT, 'brand' => CardBrand::VISA, 'commercial' => false],

        // Yapı Kredi (World - 0067)
        '450634' => ['bankCode' => '0067', 'bankName' => 'Yapı Kredi', 'family' => CardFamily::WORLD, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '540061' => ['bankCode' => '0067', 'bankName' => 'Yapı Kredi', 'family' => CardFamily::WORLD, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '552096' => ['bankCode' => '0067', 'bankName' => 'Yapı Kredi', 'family' => CardFamily::WORLD, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],
        '404809' => ['bankCode' => '0067', 'bankName' => 'Yapı Kredi', 'family' => CardFamily::WORLD, 'type' => CardType::DEBIT, 'brand' => CardBrand::VISA, 'commercial' => false],

        // Akbank (Axess - 0046)
        '435508' => ['bankCode' => '0046', 'bankName' => 'Akbank', 'family' => CardFamily::AXESS, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '557113' => ['bankCode' => '0046', 'bankName' => 'Akbank', 'family' => CardFamily::AXESS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '552608' => ['bankCode' => '0046', 'bankName' => 'Akbank', 'family' => CardFamily::AXESS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],
        '474308' => ['bankCode' => '0046', 'bankName' => 'Akbank', 'family' => CardFamily::AXESS, 'type' => CardType::DEBIT, 'brand' => CardBrand::VISA, 'commercial' => false],

        // Halkbank (Paraf - 0012)
        '498519' => ['bankCode' => '0012', 'bankName' => 'Halkbank', 'family' => CardFamily::PARAF, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '552879' => ['bankCode' => '0012', 'bankName' => 'Halkbank', 'family' => CardFamily::PARAF, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '558513' => ['bankCode' => '0012', 'bankName' => 'Halkbank', 'family' => CardFamily::PARAF, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],

        // QNB Bank (CardFinans - 0111)
        '435627' => ['bankCode' => '0111', 'bankName' => 'QNB Bank', 'family' => CardFamily::CARDFINANS, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '531157' => ['bankCode' => '0111', 'bankName' => 'QNB Bank', 'family' => CardFamily::CARDFINANS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '552143' => ['bankCode' => '0111', 'bankName' => 'QNB Bank', 'family' => CardFamily::CARDFINANS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],

        // Kuveyt Türk (Sağlam Kart - 0205)
        '402589' => ['bankCode' => '0205', 'bankName' => 'Kuveyt Türk', 'family' => CardFamily::SAGLAM_KART, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '525864' => ['bankCode' => '0205', 'bankName' => 'Kuveyt Türk', 'family' => CardFamily::SAGLAM_KART, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '511660' => ['bankCode' => '0205', 'bankName' => 'Kuveyt Türk', 'family' => CardFamily::SAGLAM_KART, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],
        '979207' => ['bankCode' => '0205', 'bankName' => 'Kuveyt Türk', 'family' => CardFamily::SAGLAM_KART, 'type' => CardType::DEBIT, 'brand' => CardBrand::TROY, 'commercial' => false],

        // Ziraat Bankası (Bankkart Combo - 0010)
        '454671' => ['bankCode' => '0010', 'bankName' => 'Ziraat Bankası', 'family' => CardFamily::BANKKART_COMBO, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '547287' => ['bankCode' => '0010', 'bankName' => 'Ziraat Bankası', 'family' => CardFamily::BANKKART_COMBO, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '453955' => ['bankCode' => '0010', 'bankName' => 'Ziraat Bankası', 'family' => CardFamily::BANKKART_COMBO, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => true],
        '979201' => ['bankCode' => '0010', 'bankName' => 'Ziraat Bankası', 'family' => CardFamily::BANKKART_COMBO, 'type' => CardType::DEBIT, 'brand' => CardBrand::TROY, 'commercial' => false],

        // VakıfBank (World - 0015)
        '411724' => ['bankCode' => '0015', 'bankName' => 'VakıfBank', 'family' => CardFamily::WORLD, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '540036' => ['bankCode' => '0015', 'bankName' => 'VakıfBank', 'family' => CardFamily::WORLD, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '547244' => ['bankCode' => '0015', 'bankName' => 'VakıfBank', 'family' => CardFamily::WORLD, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],

        // TEB (Bonus - 0032)
        '489494' => ['bankCode' => '0032', 'bankName' => 'TEB', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '540435' => ['bankCode' => '0032', 'bankName' => 'TEB', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],

        // DenizBank (Bonus - 0134)
        '460345' => ['bankCode' => '0134', 'bankName' => 'DenizBank', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::VISA, 'commercial' => false],
        '543358' => ['bankCode' => '0134', 'bankName' => 'DenizBank', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => false],
        '552095' => ['bankCode' => '0134', 'bankName' => 'DenizBank', 'family' => CardFamily::BONUS, 'type' => CardType::CREDIT, 'brand' => CardBrand::MASTERCARD, 'commercial' => true],
    ];

    public function lookup(string $bin): ?BinInfo
    {
        $candidates = [];
        if (strlen($bin) >= 8) {
            $candidates[] = substr($bin, 0, 8);
        }
        if (strlen($bin) >= 6) {
            $candidates[] = substr($bin, 0, 6);
        }

        foreach ($candidates as $candidate) {
            $entry = self::ENTRIES[$candidate] ?? null;
            if ($entry !== null) {
                return new BinInfo(
                    bin: $candidate,
                    bankCode: $entry['bankCode'],
                    bankName: $entry['bankName'],
                    cardFamily: $entry['family'],
                    cardType: $entry['type'],
                    cardBrand: $entry['brand'],
                    isCommercial: $entry['commercial'],
                    countryCode: 'TR',
                    source: 'yerlesik_katalog',
                    matched: true,
                );
            }
        }

        return null;
    }

    /**
     * @return array<int|string, array{bankCode: string, bankName: string, family: CardFamily, type: CardType, brand: CardBrand, commercial: bool}>
     */
    public static function allEntries(): array
    {
        return self::ENTRIES;
    }
}
