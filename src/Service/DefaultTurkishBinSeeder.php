<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use LiveUX\PosBundle\Entity\BinKayit;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Repository\BinKayitRepository;

/**
 * Yerel BIN tablosunu yerleşik Türkiye kataloğundan veya JSON/CSV dosyasından senkronize eder.
 */
final readonly class DefaultTurkishBinSeeder
{
    public function __construct(
        private BinKayitRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array{eklenen: int, guncellenen: int}
     */
    public function seedBuiltinCatalog(): array
    {
        $eklenen = 0;
        $guncellenen = 0;

        foreach (DefaultTurkishBinCatalog::allEntries() as $binKey => $entry) {
            $bin = (string) $binKey;
            $existing = $this->repository->findByExactBin($bin);
            if ($existing instanceof BinKayit) {
                $existing
                    ->setBankaKodu($entry['bankCode'])
                    ->setBankaAdi($entry['bankName'])
                    ->setKartAilesi($entry['family'])
                    ->setKartTipi($entry['type'])
                    ->setKartMarkasi($entry['brand'])
                    ->setTicariKart($entry['commercial'])
                    ->setKaynak('yerlesik_katalog');
                ++$guncellenen;
                continue;
            }

            $kayit = new BinKayit(
                bin: $bin,
                bankaKodu: $entry['bankCode'],
                bankaAdi: $entry['bankName'],
                kartAilesi: $entry['family'],
                kartTipi: $entry['type'],
                kartMarkasi: $entry['brand'],
                ticariKart: $entry['commercial'],
                kaynak: 'yerlesik_katalog',
            );
            $this->entityManager->persist($kayit);
            ++$eklenen;
        }

        $this->entityManager->flush();

        return ['eklenen' => $eklenen, 'guncellenen' => $guncellenen];
    }

    /**
     * Harici JSON dosyasından BIN kayıtlarını içe aktarır.
     *
     * @return array{eklenen: int, guncellenen: int, atlanan: int}
     */
    public function importFromJsonFile(string $filePath, string $source = 'dis_json'): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \InvalidArgumentException(sprintf('BIN JSON dosyası okunamadı: %s', $filePath));
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new \RuntimeException(sprintf('BIN JSON dosyası açılamadı: %s', $filePath));
        }

        $decoded = json_decode($content, true, 16, \JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('BIN JSON dosyası geçerli bir kayıt listesi içermelidir.');
        }

        $eklenen = 0;
        $guncellenen = 0;
        $atlanan = 0;

        foreach ($decoded as $row) {
            if (!is_array($row)) {
                ++$atlanan;
                continue;
            }

            $rawBin = is_scalar($row['bin'] ?? null) ? preg_replace('/\D+/', '', (string) $row['bin']) : '';
            if (!is_string($rawBin) || (strlen($rawBin) !== 6 && strlen($rawBin) !== 8)) {
                ++$atlanan;
                continue;
            }

            $bankCode = self::scalarString($row['bank_code'] ?? $row['banka_kodu'] ?? null, '0000');
            $bankName = self::scalarString($row['bank_name'] ?? $row['banka_adi'] ?? null, 'Bilinmeyen Banka');
            $familyRaw = strtolower(self::scalarString($row['card_family'] ?? $row['kart_ailesi'] ?? null, CardFamily::OTHER->value));
            $typeRaw = strtoupper(self::scalarString($row['card_type'] ?? $row['kart_tipi'] ?? null, CardType::CREDIT->value));
            $brandRaw = strtoupper(self::scalarString($row['card_brand'] ?? $row['kart_markasi'] ?? null, ''));

            $family = CardFamily::tryFrom($familyRaw) ?? CardFamily::OTHER;
            $type = CardType::tryFrom($typeRaw) ?? CardType::CREDIT;
            $brand = CardBrand::tryFrom($brandRaw) ?? CardBrand::detectFromBin($rawBin);
            $commercial = (bool) ($row['is_commercial'] ?? $row['ticari_kart'] ?? false);
            $country = strtoupper(substr(self::scalarString($row['country_code'] ?? $row['ulke_kodu'] ?? null, 'TR'), 0, 2));

            $existing = $this->repository->findByExactBin($rawBin);
            if ($existing instanceof BinKayit) {
                $existing
                    ->setBankaKodu($bankCode)
                    ->setBankaAdi($bankName)
                    ->setKartAilesi($family)
                    ->setKartTipi($type)
                    ->setKartMarkasi($brand)
                    ->setTicariKart($commercial)
                    ->setUlkeKodu($country)
                    ->setKaynak($source);
                ++$guncellenen;
                continue;
            }

            $this->entityManager->persist(new BinKayit(
                bin: $rawBin,
                bankaKodu: $bankCode,
                bankaAdi: $bankName,
                kartAilesi: $family,
                kartTipi: $type,
                kartMarkasi: $brand,
                ticariKart: $commercial,
                ulkeKodu: $country,
                kaynak: $source,
            ));
            ++$eklenen;
        }

        $this->entityManager->flush();

        return ['eklenen' => $eklenen, 'guncellenen' => $guncellenen, 'atlanan' => $atlanan];
    }

    private static function scalarString(mixed $value, string $default): string
    {
        if (!is_scalar($value)) {
            return $default;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : $default;
    }
}
