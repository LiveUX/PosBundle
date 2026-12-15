<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;

/**
 * Yerel 6 ve 8 haneli BIN tablosu kaydı.
 */
#[ORM\Entity]
#[ORM\Table(name: 'liveux_pos_bin')]
#[ORM\Index(name: 'idx_liveux_pos_bin_banka', columns: ['banka_kodu'])]
#[ORM\Index(name: 'idx_liveux_pos_bin_aile', columns: ['kart_ailesi'])]
class BinKayit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null; /** @phpstan-ignore property.unusedType */
    #[ORM\Column(type: Types::STRING, length: 8, unique: true)]
    private string $bin;

    #[ORM\Column(name: 'bin_uzunlugu', type: Types::SMALLINT)]
    private int $binUzunlugu;

    #[ORM\Column(name: 'banka_kodu', type: Types::STRING, length: 16)]
    private string $bankaKodu;

    #[ORM\Column(name: 'banka_adi', type: Types::STRING, length: 120)]
    private string $bankaAdi;

    #[ORM\Column(name: 'kart_ailesi', type: Types::STRING, length: 32, enumType: CardFamily::class)]
    private CardFamily $kartAilesi;

    #[ORM\Column(name: 'kart_tipi', type: Types::STRING, length: 16, enumType: CardType::class)]
    private CardType $kartTipi;

    #[ORM\Column(name: 'kart_markasi', type: Types::STRING, length: 16, enumType: CardBrand::class)]
    private CardBrand $kartMarkasi;

    #[ORM\Column(name: 'ticari_kart', type: Types::BOOLEAN)]
    private bool $ticariKart = false;

    #[ORM\Column(name: 'ulke_kodu', type: Types::STRING, length: 2)]
    private string $ulkeKodu = 'TR';

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $kaynak = 'yerel';

    #[ORM\Column(name: 'guncellenme_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $guncellenmeTarihi;

    public function __construct(
        string $bin,
        string $bankaKodu,
        string $bankaAdi,
        CardFamily $kartAilesi,
        CardType $kartTipi = CardType::CREDIT,
        ?CardBrand $kartMarkasi = null,
        bool $ticariKart = false,
        string $ulkeKodu = 'TR',
        string $kaynak = 'yerel',
    ) {
        $digits = preg_replace('/\D+/', '', $bin) ?? '';
        $len = strlen($digits);
        if ($len !== 6 && $len !== 8) {
            throw new \InvalidArgumentException('BIN değeri 6 veya 8 haneli rakamlardan oluşmalıdır.');
        }

        $this->bin = $digits;
        $this->binUzunlugu = $len;
        $this->bankaKodu = trim($bankaKodu);
        $this->bankaAdi = trim($bankaAdi);
        $this->kartAilesi = $kartAilesi;
        $this->kartTipi = $kartTipi;
        $this->kartMarkasi = $kartMarkasi ?? CardBrand::detectFromBin($digits);
        $this->ticariKart = $ticariKart;
        $this->ulkeKodu = strtoupper(substr(trim($ulkeKodu), 0, 2)) ?: 'TR';
        $this->kaynak = trim($kaynak) !== '' ? trim($kaynak) : 'yerel';
        $this->guncellenmeTarihi = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBin(): string
    {
        return $this->bin;
    }

    public function getBinUzunlugu(): int
    {
        return $this->binUzunlugu;
    }

    public function getBankaKodu(): string
    {
        return $this->bankaKodu;
    }

    public function setBankaKodu(string $bankaKodu): self
    {
        $this->bankaKodu = trim($bankaKodu);
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getBankaAdi(): string
    {
        return $this->bankaAdi;
    }

    public function setBankaAdi(string $bankaAdi): self
    {
        $this->bankaAdi = trim($bankaAdi);
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getKartAilesi(): CardFamily
    {
        return $this->kartAilesi;
    }

    public function setKartAilesi(CardFamily $kartAilesi): self
    {
        $this->kartAilesi = $kartAilesi;
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getKartTipi(): CardType
    {
        return $this->kartTipi;
    }

    public function setKartTipi(CardType $kartTipi): self
    {
        $this->kartTipi = $kartTipi;
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getKartMarkasi(): CardBrand
    {
        return $this->kartMarkasi;
    }

    public function setKartMarkasi(CardBrand $kartMarkasi): self
    {
        $this->kartMarkasi = $kartMarkasi;
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function isTicariKart(): bool
    {
        return $this->ticariKart;
    }

    public function setTicariKart(bool $ticariKart): self
    {
        $this->ticariKart = $ticariKart;
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getUlkeKodu(): string
    {
        return $this->ulkeKodu;
    }

    public function setUlkeKodu(string $ulkeKodu): self
    {
        $this->ulkeKodu = strtoupper(substr(trim($ulkeKodu), 0, 2)) ?: 'TR';
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getKaynak(): string
    {
        return $this->kaynak;
    }

    public function setKaynak(string $kaynak): self
    {
        $this->kaynak = trim($kaynak) !== '' ? trim($kaynak) : 'yerel';
        $this->guncellenmeTarihi = new \DateTimeImmutable();

        return $this;
    }

    public function getGuncellenmeTarihi(): \DateTimeImmutable
    {
        return $this->guncellenmeTarihi;
    }
}
