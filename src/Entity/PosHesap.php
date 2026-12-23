<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use SortDirection;

/**
 * Admin panelinden yönetilebilen banka veya opsiyonel aracı Sanal POS hesabı.
 * Tüm hassas kimlik bilgileri AES-256-GCM ile şifrelenmiş olarak saklanır.
 */
#[ORM\Entity]
#[ORM\Table(name: 'liveux_pos_hesap')]
#[ORM\Index(name: 'idx_liveux_pos_hesap_aktif_aile', columns: ['aktif', 'kart_ailesi'])]
#[ORM\Index(name: 'idx_liveux_pos_hesap_banka', columns: ['banka_kodu'])]
class PosHesap
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null; /** @phpstan-ignore property.unusedType */
    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    private string $kod;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $ad;

    #[ORM\Column(type: Types::STRING, length: 40, enumType: PosProvider::class)]
    private PosProvider $saglayici;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: PosEnvironment::class)]
    private PosEnvironment $ortam = PosEnvironment::TEST;

    #[ORM\Column(name: 'kart_ailesi', type: Types::STRING, length: 32, nullable: true, enumType: CardFamily::class)]
    private ?CardFamily $kartAilesi = null;

    #[ORM\Column(name: 'banka_kodu', type: Types::STRING, length: 16, nullable: true)]
    private ?string $bankaKodu = null;

    #[ORM\Column(name: 'uc_ds_modu', type: Types::STRING, length: 24, enumType: ThreeDsMode::class)]
    private ThreeDsMode $ucDsModu = ThreeDsMode::AUTO;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $aktif = true;

    #[ORM\Column(name: 'varsayilan_yedek', type: Types::BOOLEAN)]
    private bool $varsayilanYedek = false;

    #[ORM\Column(type: Types::INTEGER)]
    private int $oncelik = 0;

    #[ORM\Column(name: 'taksit_aktif', type: Types::BOOLEAN)]
    private bool $taksitAktif = true;

    #[ORM\Column(name: 'vade_farki_musteriye_yansit', type: Types::BOOLEAN)]
    private bool $vadeFarkiMusteriyeYansit = false;

    #[ORM\Column(name: 'min_taksit_tutari_kurus', type: Types::INTEGER)]
    private int $minTaksitTutariKurus = 10000;

    #[ORM\Column(name: 'ticari_kart_taksit_aktif', type: Types::BOOLEAN)]
    private bool $ticariKartTaksitAktif = true;

    #[ORM\Column(name: 'mobil_kirilim_px', type: Types::INTEGER)]
    private int $mobilKirilimPx = 640;

    #[ORM\Column(name: 'uc_ds_hash_kontrol_devre_disi', type: Types::BOOLEAN)]
    private bool $ucDsHashKontrolDevreDisi = false;

    /**
     * AES-256-GCM ile şifrelenmiş JSON kimlik paketi.
     */
    #[ORM\Column(name: 'kimlik_bilgileri_sifreli', type: Types::TEXT, nullable: true)]
    private ?string $kimlikBilgileriSifreli = null;

    /**
     * @var array<string, string>|null
     */
    #[ORM\Column(name: 'ozel_uc_noktalar', type: Types::JSON, nullable: true)]
    private ?array $ozelUcNoktalar = null;

    /**
     * @var Collection<int, PosTaksitOran>
     */
    #[ORM\OneToMany(targetEntity: PosTaksitOran::class, mappedBy: 'posHesap', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['taksitSayisi' => SortDirection::Ascending])]
    private Collection $taksitOranlari;

    #[ORM\Column(name: 'olusturulma_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $olusturulmaTarihi;

    #[ORM\Column(name: 'guncellenme_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $guncellenmeTarihi;

    public function __construct(
        string $kod,
        string $ad,
        PosProvider $saglayici,
        PosEnvironment $ortam = PosEnvironment::TEST,
    ) {
        $this->kod = strtolower(trim($kod));
        $this->ad = trim($ad);
        $this->saglayici = $saglayici;
        $this->ortam = $ortam;
        $this->kartAilesi = $saglayici->defaultCardFamily();
        $this->bankaKodu = $saglayici->defaultBankCode();
        $this->taksitOranlari = new ArrayCollection();
        $now = new \DateTimeImmutable();
        $this->olusturulmaTarihi = $now;
        $this->guncellenmeTarihi = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKod(): string
    {
        return $this->kod;
    }

    public function setKod(string $kod): self
    {
        $this->kod = strtolower(trim($kod));
        $this->dokun();

        return $this;
    }

    public function getAd(): string
    {
        return $this->ad;
    }

    public function setAd(string $ad): self
    {
        $this->ad = trim($ad);
        $this->dokun();

        return $this;
    }

    public function getSaglayici(): PosProvider
    {
        return $this->saglayici;
    }

    public function setSaglayici(PosProvider $saglayici): self
    {
        $this->saglayici = $saglayici;
        $this->dokun();

        return $this;
    }

    public function getOrtam(): PosEnvironment
    {
        return $this->ortam;
    }

    public function setOrtam(PosEnvironment $ortam): self
    {
        $this->ortam = $ortam;
        $this->dokun();

        return $this;
    }

    public function getKartAilesi(): ?CardFamily
    {
        return $this->kartAilesi;
    }

    public function setKartAilesi(?CardFamily $kartAilesi): self
    {
        $this->kartAilesi = $kartAilesi;
        $this->dokun();

        return $this;
    }

    public function getBankaKodu(): ?string
    {
        return $this->bankaKodu;
    }

    public function setBankaKodu(?string $bankaKodu): self
    {
        $this->bankaKodu = $bankaKodu !== null && trim($bankaKodu) !== '' ? trim($bankaKodu) : null;
        $this->dokun();

        return $this;
    }

    public function getUcDsModu(): ThreeDsMode
    {
        return $this->ucDsModu;
    }

    public function setUcDsModu(ThreeDsMode $ucDsModu): self
    {
        $this->ucDsModu = $ucDsModu;
        $this->dokun();

        return $this;
    }

    public function isAktif(): bool
    {
        return $this->aktif;
    }

    public function setAktif(bool $aktif): self
    {
        $this->aktif = $aktif;
        $this->dokun();

        return $this;
    }

    public function isVarsayilanYedek(): bool
    {
        return $this->varsayilanYedek;
    }

    public function setVarsayilanYedek(bool $varsayilanYedek): self
    {
        $this->varsayilanYedek = $varsayilanYedek;
        $this->dokun();

        return $this;
    }

    public function getOncelik(): int
    {
        return $this->oncelik;
    }

    public function setOncelik(int $oncelik): self
    {
        $this->oncelik = $oncelik;
        $this->dokun();

        return $this;
    }

    public function isTaksitAktif(): bool
    {
        return $this->taksitAktif;
    }

    public function setTaksitAktif(bool $taksitAktif): self
    {
        $this->taksitAktif = $taksitAktif;
        $this->dokun();

        return $this;
    }

    public function isVadeFarkiMusteriyeYansit(): bool
    {
        return $this->vadeFarkiMusteriyeYansit;
    }

    public function setVadeFarkiMusteriyeYansit(bool $vadeFarkiMusteriyeYansit): self
    {
        $this->vadeFarkiMusteriyeYansit = $vadeFarkiMusteriyeYansit;
        $this->dokun();

        return $this;
    }

    public function getMinTaksitTutariKurus(): int
    {
        return $this->minTaksitTutariKurus;
    }

    public function setMinTaksitTutariKurus(int $minTaksitTutariKurus): self
    {
        $this->minTaksitTutariKurus = max(0, $minTaksitTutariKurus);
        $this->dokun();

        return $this;
    }

    public function isTicariKartTaksitAktif(): bool
    {
        return $this->ticariKartTaksitAktif;
    }

    public function setTicariKartTaksitAktif(bool $ticariKartTaksitAktif): self
    {
        $this->ticariKartTaksitAktif = $ticariKartTaksitAktif;
        $this->dokun();

        return $this;
    }

    public function getMobilKirilimPx(): int
    {
        return $this->mobilKirilimPx;
    }

    public function setMobilKirilimPx(int $mobilKirilimPx): self
    {
        $this->mobilKirilimPx = max(320, min(1280, $mobilKirilimPx));
        $this->dokun();

        return $this;
    }

    public function isUcDsHashKontrolDevreDisi(): bool
    {
        return $this->ucDsHashKontrolDevreDisi;
    }

    public function setUcDsHashKontrolDevreDisi(bool $ucDsHashKontrolDevreDisi): self
    {
        $this->ucDsHashKontrolDevreDisi = $ucDsHashKontrolDevreDisi;
        $this->dokun();

        return $this;
    }

    public function getKimlikBilgileriSifreli(): ?string
    {
        return $this->kimlikBilgileriSifreli;
    }

    public function setKimlikBilgileriSifreli(?string $kimlikBilgileriSifreli): self
    {
        $this->kimlikBilgileriSifreli = $kimlikBilgileriSifreli;
        $this->dokun();

        return $this;
    }

    public function hasKimlikBilgileri(): bool
    {
        return $this->kimlikBilgileriSifreli !== null && $this->kimlikBilgileriSifreli !== '';
    }

    /**
     * @return array<string, string>
     */
    public function getOzelUcNoktalar(): array
    {
        return $this->ozelUcNoktalar ?? [];
    }

    /**
     * @param array<string, string>|null $ozelUcNoktalar
     */
    public function setOzelUcNoktalar(?array $ozelUcNoktalar): self
    {
        $this->ozelUcNoktalar = $ozelUcNoktalar;
        $this->dokun();

        return $this;
    }

    /**
     * @return Collection<int, PosTaksitOran>
     */
    public function getTaksitOranlari(): Collection
    {
        return $this->taksitOranlari;
    }

    public function addTaksitOran(PosTaksitOran $oran): self
    {
        if (!$this->taksitOranlari->contains($oran)) {
            $this->taksitOranlari->add($oran);
            $oran->setPosHesap($this);
        }

        return $this;
    }

    public function removeTaksitOran(PosTaksitOran $oran): self
    {
        $this->taksitOranlari->removeElement($oran);

        return $this;
    }

    public function getOlusturulmaTarihi(): \DateTimeImmutable
    {
        return $this->olusturulmaTarihi;
    }

    public function getGuncellenmeTarihi(): \DateTimeImmutable
    {
        return $this->guncellenmeTarihi;
    }

    private function dokun(): void
    {
        $this->guncellenmeTarihi = new \DateTimeImmutable();
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'kod' => $this->kod,
            'ad' => $this->ad,
            'saglayici' => $this->saglayici->value,
            'ortam' => $this->ortam->value,
            'aktif' => $this->aktif,
            'varsayilanYedek' => $this->varsayilanYedek,
            'kimlikBilgileriSifreli' => $this->hasKimlikBilgileri() ? '[ŞİFRELİ]' : null,
        ];
    }
}
