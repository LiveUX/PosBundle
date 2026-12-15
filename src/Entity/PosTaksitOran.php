<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * POS hesabı bazlı taksit oranları, minimum tutar ve B2B ticari kart kuralları.
 */
#[ORM\Entity]
#[ORM\Table(name: 'liveux_pos_taksit_oran')]
#[ORM\UniqueConstraint(name: 'uniq_liveux_pos_taksit_kural', columns: ['pos_hesap_id', 'taksit_sayisi', 'sadece_ticari'])]
class PosTaksitOran
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null; /** @phpstan-ignore property.unusedType */
    #[ORM\ManyToOne(targetEntity: PosHesap::class, inversedBy: 'taksitOranlari')]
    #[ORM\JoinColumn(name: 'pos_hesap_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private PosHesap $posHesap;

    #[ORM\Column(name: 'taksit_sayisi', type: Types::SMALLINT)]
    private int $taksitSayisi;

    /**
     * Yüzde komisyon oranı (ör. "2.4500" = %2,45).
     */
    #[ORM\Column(name: 'komisyon_orani', type: Types::DECIMAL, precision: 7, scale: 4)]
    private string $komisyonOrani;

    #[ORM\Column(name: 'min_tutar_kurus', type: Types::INTEGER, nullable: true)]
    private ?int $minTutarKurus = null;

    #[ORM\Column(name: 'max_tutar_kurus', type: Types::INTEGER, nullable: true)]
    private ?int $maxTutarKurus = null;

    #[ORM\Column(name: 'bireysel_gecerli', type: Types::BOOLEAN)]
    private bool $bireyselGecerli = true;

    #[ORM\Column(name: 'ticari_gecerli', type: Types::BOOLEAN)]
    private bool $ticariGecerli = true;

    #[ORM\Column(name: 'sadece_ticari', type: Types::BOOLEAN)]
    private bool $sadeceTicari = false;

    /**
     * Null ise POS hesabının genel ayarı uygulanır; true/false ise bu taksit satırına özel geçersiz kılar.
     */
    #[ORM\Column(name: 'vade_farki_musteriye_yansit_override', type: Types::BOOLEAN, nullable: true)]
    private ?bool $vadeFarkiMusteriyeYansitOverride = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $aktif = true;

    public function __construct(
        PosHesap $posHesap,
        int $taksitSayisi,
        string $komisyonOrani = '0.0000',
    ) {
        if ($taksitSayisi < 1 || $taksitSayisi > 18) {
            throw new \InvalidArgumentException('Taksit sayısı 1 ile 18 arasında olmalıdır.');
        }

        $this->posHesap = $posHesap;
        $this->taksitSayisi = $taksitSayisi;
        $this->komisyonOrani = self::formatRate($komisyonOrani);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPosHesap(): PosHesap
    {
        return $this->posHesap;
    }

    public function setPosHesap(PosHesap $posHesap): self
    {
        $this->posHesap = $posHesap;

        return $this;
    }

    public function getTaksitSayisi(): int
    {
        return $this->taksitSayisi;
    }

    public function setTaksitSayisi(int $taksitSayisi): self
    {
        if ($taksitSayisi < 1 || $taksitSayisi > 18) {
            throw new \InvalidArgumentException('Taksit sayısı 1 ile 18 arasında olmalıdır.');
        }

        $this->taksitSayisi = $taksitSayisi;

        return $this;
    }

    public function getKomisyonOrani(): string
    {
        return $this->komisyonOrani;
    }

    public function setKomisyonOrani(string $komisyonOrani): self
    {
        $this->komisyonOrani = self::formatRate($komisyonOrani);

        return $this;
    }

    public function getMinTutarKurus(): ?int
    {
        return $this->minTutarKurus;
    }

    public function setMinTutarKurus(?int $minTutarKurus): self
    {
        $this->minTutarKurus = $minTutarKurus !== null ? max(0, $minTutarKurus) : null;

        return $this;
    }

    public function getMaxTutarKurus(): ?int
    {
        return $this->maxTutarKurus;
    }

    public function setMaxTutarKurus(?int $maxTutarKurus): self
    {
        $this->maxTutarKurus = $maxTutarKurus !== null ? max(0, $maxTutarKurus) : null;

        return $this;
    }

    public function isBireyselGecerli(): bool
    {
        return $this->bireyselGecerli;
    }

    public function setBireyselGecerli(bool $bireyselGecerli): self
    {
        $this->bireyselGecerli = $bireyselGecerli;

        return $this;
    }

    public function isTicariGecerli(): bool
    {
        return $this->ticariGecerli;
    }

    public function setTicariGecerli(bool $ticariGecerli): self
    {
        $this->ticariGecerli = $ticariGecerli;

        return $this;
    }

    public function isSadeceTicari(): bool
    {
        return $this->sadeceTicari;
    }

    public function setSadeceTicari(bool $sadeceTicari): self
    {
        $this->sadeceTicari = $sadeceTicari;
        if ($sadeceTicari) {
            $this->bireyselGecerli = false;
            $this->ticariGecerli = true;
        }

        return $this;
    }

    public function getVadeFarkiMusteriyeYansitOverride(): ?bool
    {
        return $this->vadeFarkiMusteriyeYansitOverride;
    }

    public function setVadeFarkiMusteriyeYansitOverride(?bool $override): self
    {
        $this->vadeFarkiMusteriyeYansitOverride = $override;

        return $this;
    }

    public function isAktif(): bool
    {
        return $this->aktif;
    }

    public function setAktif(bool $aktif): self
    {
        $this->aktif = $aktif;

        return $this;
    }

    private static function formatRate(string $rate): string
    {
        $normalized = str_replace(',', '.', trim($rate));
        if (!is_numeric($normalized)) {
            throw new \InvalidArgumentException('Komisyon oranı geçerli bir sayı olmalıdır.');
        }

        $float = (float) $normalized;
        if ($float < 0.0 || $float > 99.9999) {
            throw new \InvalidArgumentException('Komisyon oranı 0 ile 99.9999 arasında olmalıdır.');
        }

        return number_format($float, 4, '.', '');
    }
}
