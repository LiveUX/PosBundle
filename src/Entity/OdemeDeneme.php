<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PaymentAttemptStatus;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Exception\PosRefundException;
use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Security\CardMasker;
use LiveUX\PosBundle\Security\SensitiveDataSanitizer;
use Symfony\Component\Uid\Uuid;

/**
 * Session/cookie bağımsız 3D Secure yaşam döngüsü, idempotency kilidi,
 * maskeli kart özeti ve iptal/iade takibini tutan ödeme denemesi varlığı.
 */
#[ORM\Entity]
#[ORM\Table(name: 'liveux_pos_odeme_deneme')]
#[ORM\Index(name: 'idx_liveux_pos_deneme_siparis', columns: ['siparis_referansi'])]
#[ORM\Index(name: 'idx_liveux_pos_deneme_durum', columns: ['durum', 'son_gecerlilik_tarihi'])]
#[ORM\Index(name: 'idx_liveux_pos_deneme_hesap', columns: ['pos_hesap_kodu'])]
class OdemeDeneme
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 36)]
    private string $id;

    #[ORM\Column(name: 'siparis_referansi', type: Types::STRING, length: 128)]
    private string $siparisReferansi;

    #[ORM\Column(name: 'pos_hesap_kodu', type: Types::STRING, length: 64)]
    private string $posHesapKodu;

    #[ORM\Column(type: Types::STRING, length: 40, enumType: PosProvider::class)]
    private PosProvider $saglayici;

    #[ORM\Column(name: 'kart_ailesi', type: Types::STRING, length: 32, nullable: true, enumType: CardFamily::class)]
    private ?CardFamily $kartAilesi = null;

    #[ORM\Column(name: 'kart_tipi', type: Types::STRING, length: 16, enumType: CardType::class)]
    private CardType $kartTipi = CardType::UNKNOWN;

    #[ORM\Column(name: 'ticari_kart', type: Types::BOOLEAN)]
    private bool $ticariKart = false;

    /**
     * Yalnızca ilk 6 + yıldızlar + son 4 hane biçiminde maskeli kart numarası.
     */
    #[ORM\Column(name: 'maskeli_kart_no', type: Types::STRING, length: 24, nullable: true)]
    private ?string $maskeliKartNo = null;

    #[ORM\Column(name: 'para_birimi', type: Types::STRING, length: 3, enumType: Currency::class)]
    private Currency $paraBirimi;

    #[ORM\Column(name: 'baz_tutar_kurus', type: Types::INTEGER)]
    private int $bazTutarKurus;

    #[ORM\Column(name: 'komisyon_tutari_kurus', type: Types::INTEGER)]
    private int $komisyonTutariKurus = 0;

    #[ORM\Column(name: 'musteri_vade_farki_kurus', type: Types::INTEGER)]
    private int $musteriVadeFarkiKurus = 0;

    #[ORM\Column(name: 'toplam_tutar_kurus', type: Types::INTEGER)]
    private int $toplamTutarKurus;

    #[ORM\Column(name: 'iade_edilen_tutar_kurus', type: Types::INTEGER)]
    private int $iadeEdilenTutarKurus = 0;

    #[ORM\Column(name: 'taksit_sayisi', type: Types::SMALLINT)]
    private int $taksitSayisi = 1;

    #[ORM\Column(name: 'vade_farki_musteriye_yansitildi', type: Types::BOOLEAN)]
    private bool $vadeFarkiMusteriyeYansitildi = false;

    #[ORM\Column(name: 'uc_ds_modu', type: Types::STRING, length: 24, enumType: ThreeDsMode::class)]
    private ThreeDsMode $ucDsModu = ThreeDsMode::MODAL_IFRAME;

    #[ORM\Column(type: Types::STRING, length: 32, enumType: PaymentAttemptStatus::class)]
    private PaymentAttemptStatus $durum = PaymentAttemptStatus::INITIATED;

    #[ORM\Column(name: 'callback_imza', type: Types::STRING, length: 128)]
    private string $callbackImza;

    #[ORM\Column(name: 'banka_siparis_no', type: Types::STRING, length: 64, unique: true)]
    private string $bankaSiparisNo;

    #[ORM\Column(name: 'banka_uzak_siparis_no', type: Types::STRING, length: 128, nullable: true)]
    private ?string $bankaUzakSiparisNo = null;

    #[ORM\Column(name: 'banka_islem_no', type: Types::STRING, length: 128, nullable: true)]
    private ?string $bankaIslemNo = null;

    #[ORM\Column(name: 'banka_referans_no', type: Types::STRING, length: 128, nullable: true)]
    private ?string $bankaReferansNo = null;

    #[ORM\Column(name: 'banka_onay_kodu', type: Types::STRING, length: 64, nullable: true)]
    private ?string $bankaOnayKodu = null;

    #[ORM\Column(name: 'banka_odeme_modeli', type: Types::STRING, length: 32, nullable: true)]
    private ?string $bankaOdemeModeli = null;

    #[ORM\Column(name: 'hata_kodu', type: Types::STRING, length: 64, nullable: true)]
    private ?string $hataKodu = null;

    #[ORM\Column(name: 'hata_mesaji', type: Types::STRING, length: 500, nullable: true)]
    private ?string $hataMesaji = null;

    #[ORM\Column(name: 'basarili_donus_url', type: Types::STRING, length: 512, nullable: true)]
    private ?string $basariliDonusUrl = null;

    #[ORM\Column(name: 'basarisiz_donus_url', type: Types::STRING, length: 512, nullable: true)]
    private ?string $basarisizDonusUrl = null;

    #[ORM\Column(name: 'musteri_ip', type: Types::STRING, length: 45, nullable: true)]
    private ?string $musteriIp = null;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'ek_veri', type: Types::JSON)]
    private array $ekVeri = [];

    #[ORM\Column(name: 'son_gecerlilik_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $sonGecerlilikTarihi;

    #[ORM\Column(name: 'tamamlanma_tarihi', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $tamamlanmaTarihi = null;

    #[ORM\Column(name: 'olusturulma_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $olusturulmaTarihi;

    #[ORM\Column(name: 'guncellenme_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $guncellenmeTarihi;

    /**
     * @param array<string, mixed> $ekVeri
     */
    public function __construct(
        string $siparisReferansi,
        string $posHesapKodu,
        PosProvider $saglayici,
        Currency $paraBirimi,
        int $bazTutarKurus,
        int $toplamTutarKurus,
        string $bankaSiparisNo,
        string $callbackImza,
        \DateTimeImmutable $sonGecerlilikTarihi,
        ?string $id = null,
        ?\DateTimeImmutable $olusturulmaTarihi = null,
        array $ekVeri = [],
    ) {
        $this->id = $id !== null && trim($id) !== '' ? trim($id) : Uuid::v7()->toRfc4122();
        $this->siparisReferansi = trim($siparisReferansi);
        $this->posHesapKodu = trim($posHesapKodu);
        $this->saglayici = $saglayici;
        $this->paraBirimi = $paraBirimi;
        $this->bazTutarKurus = $bazTutarKurus;
        $this->toplamTutarKurus = $toplamTutarKurus;
        $this->bankaSiparisNo = trim($bankaSiparisNo);
        $this->callbackImza = $callbackImza;
        $this->sonGecerlilikTarihi = $sonGecerlilikTarihi;
        $now = $olusturulmaTarihi ?? new \DateTimeImmutable();
        $this->olusturulmaTarihi = $now;
        $this->guncellenmeTarihi = $now;
        $this->ekVeri = SensitiveDataSanitizer::sanitizeArray($ekVeri);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSiparisReferansi(): string
    {
        return $this->siparisReferansi;
    }

    public function getPosHesapKodu(): string
    {
        return $this->posHesapKodu;
    }

    public function getSaglayici(): PosProvider
    {
        return $this->saglayici;
    }

    public function getKartAilesi(): ?CardFamily
    {
        return $this->kartAilesi;
    }

    public function setKartAilesi(?CardFamily $kartAilesi): self
    {
        $this->kartAilesi = $kartAilesi;

        return $this;
    }

    public function getKartTipi(): CardType
    {
        return $this->kartTipi;
    }

    public function setKartTipi(CardType $kartTipi): self
    {
        $this->kartTipi = $kartTipi;

        return $this;
    }

    public function isTicariKart(): bool
    {
        return $this->ticariKart;
    }

    public function setTicariKart(bool $ticariKart): self
    {
        $this->ticariKart = $ticariKart;

        return $this;
    }

    public function getMaskeliKartNo(): ?string
    {
        return $this->maskeliKartNo;
    }

    public function setMaskeliKartNo(?string $maskeliKartNo): self
    {
        if ($maskeliKartNo !== null && !CardMasker::isAlreadyMasked($maskeliKartNo)) {
            throw new PosSecurityException('Veritabanına yalnızca ilk 6 ve son 4 hanesi görünen maskelenmiş kart numarası yazılabilir.');
        }

        $this->maskeliKartNo = $maskeliKartNo;

        return $this;
    }

    public function getParaBirimi(): Currency
    {
        return $this->paraBirimi;
    }

    public function getBazTutarKurus(): int
    {
        return $this->bazTutarKurus;
    }

    public function getKomisyonTutariKurus(): int
    {
        return $this->komisyonTutariKurus;
    }

    public function setKomisyonTutariKurus(int $komisyonTutariKurus): self
    {
        $this->komisyonTutariKurus = max(0, $komisyonTutariKurus);

        return $this;
    }

    public function getMusteriVadeFarkiKurus(): int
    {
        return $this->musteriVadeFarkiKurus;
    }

    public function setMusteriVadeFarkiKurus(int $musteriVadeFarkiKurus): self
    {
        $this->musteriVadeFarkiKurus = max(0, $musteriVadeFarkiKurus);

        return $this;
    }

    public function getToplamTutarKurus(): int
    {
        return $this->toplamTutarKurus;
    }

    public function getIadeEdilenTutarKurus(): int
    {
        return $this->iadeEdilenTutarKurus;
    }

    public function kalanIadeEdilebilirTutarKurus(): int
    {
        if ($this->durum === PaymentAttemptStatus::CANCELLED || $this->durum === PaymentAttemptStatus::REFUNDED) {
            return 0;
        }

        if (!$this->durum->isRefundable()) {
            return 0;
        }

        return max(0, $this->toplamTutarKurus - $this->iadeEdilenTutarKurus);
    }

    public function getTaksitSayisi(): int
    {
        return $this->taksitSayisi;
    }

    public function setTaksitSayisi(int $taksitSayisi): self
    {
        $this->taksitSayisi = max(1, $taksitSayisi);

        return $this;
    }

    public function isVadeFarkiMusteriyeYansitildi(): bool
    {
        return $this->vadeFarkiMusteriyeYansitildi;
    }

    public function setVadeFarkiMusteriyeYansitildi(bool $yansitildi): self
    {
        $this->vadeFarkiMusteriyeYansitildi = $yansitildi;

        return $this;
    }

    public function getUcDsModu(): ThreeDsMode
    {
        return $this->ucDsModu;
    }

    public function setUcDsModu(ThreeDsMode $ucDsModu): self
    {
        $this->ucDsModu = $ucDsModu;

        return $this;
    }

    public function getDurum(): PaymentAttemptStatus
    {
        return $this->durum;
    }

    public function ucDsBekliyorOlarakIsaretle(?\DateTimeImmutable $simdi = null): void
    {
        $this->durum = PaymentAttemptStatus::PENDING_3DS;
        $this->guncellenmeTarihi = $simdi ?? new \DateTimeImmutable();
    }

    public function tamamlandiOlarakIsaretle(
        ?string $bankaUzakSiparisNo,
        ?string $bankaIslemNo,
        ?string $bankaReferansNo,
        ?string $bankaOnayKodu,
        ?string $bankaOdemeModeli,
        ?\DateTimeImmutable $simdi = null,
    ): void {
        $now = $simdi ?? new \DateTimeImmutable();
        $this->durum = PaymentAttemptStatus::COMPLETED;
        $this->bankaUzakSiparisNo = $bankaUzakSiparisNo;
        $this->bankaIslemNo = $bankaIslemNo;
        $this->bankaReferansNo = $bankaReferansNo;
        $this->bankaOnayKodu = $bankaOnayKodu;
        $this->bankaOdemeModeli = $bankaOdemeModeli;
        $this->hataKodu = null;
        $this->hataMesaji = null;
        $this->tamamlanmaTarihi = $now;
        $this->guncellenmeTarihi = $now;
    }

    public function basarisizOlarakIsaretle(?string $hataKodu, ?string $hataMesaji, ?\DateTimeImmutable $simdi = null): void
    {
        $this->durum = PaymentAttemptStatus::FAILED;
        $this->hataKodu = $hataKodu !== null ? substr($hataKodu, 0, 64) : null;
        $this->hataMesaji = $hataMesaji !== null ? mb_substr($hataMesaji, 0, 500) : null;
        $this->guncellenmeTarihi = $simdi ?? new \DateTimeImmutable();
    }

    public function suresiDolduOlarakIsaretle(?\DateTimeImmutable $simdi = null): void
    {
        $this->durum = PaymentAttemptStatus::EXPIRED;
        $this->hataKodu = 'EXPIRED';
        $this->hataMesaji = '3D Secure doğrulama süresi doldu.';
        $this->guncellenmeTarihi = $simdi ?? new \DateTimeImmutable();
    }

    public function iptalOlarakIsaretle(?\DateTimeImmutable $simdi = null): void
    {
        if (!$this->durum->isVoidable() || $this->iadeEdilenTutarKurus > 0) {
            throw new PosRefundException('Yalnızca tamamlanmış ve daha önce iade edilmemiş işlemler iptal (Void) edilebilir.');
        }

        $this->durum = PaymentAttemptStatus::CANCELLED;
        $this->iadeEdilenTutarKurus = $this->toplamTutarKurus;
        $this->guncellenmeTarihi = $simdi ?? new \DateTimeImmutable();
    }

    public function iadeKaydet(int $iadeTutariKurus, ?\DateTimeImmutable $simdi = null): void
    {
        if ($iadeTutariKurus <= 0) {
            throw new PosRefundException('İade tutarı sıfırdan büyük olmalıdır.');
        }

        $kalan = $this->kalanIadeEdilebilirTutarKurus();
        if ($iadeTutariKurus > $kalan) {
            throw new PosRefundException(sprintf('Talep edilen iade tutarı (%d kuruş) kalan iade edilebilir tutarı (%d kuruş) aşıyor.', $iadeTutariKurus, $kalan));
        }

        $this->iadeEdilenTutarKurus += $iadeTutariKurus;
        $this->durum = $this->iadeEdilenTutarKurus >= $this->toplamTutarKurus
            ? PaymentAttemptStatus::REFUNDED
            : PaymentAttemptStatus::PARTIALLY_REFUNDED;
        $this->guncellenmeTarihi = $simdi ?? new \DateTimeImmutable();
    }

    public function suresiDolduMu(\DateTimeImmutable $simdi): bool
    {
        return $simdi > $this->sonGecerlilikTarihi;
    }

    public function getCallbackImza(): string
    {
        return $this->callbackImza;
    }

    public function getBankaSiparisNo(): string
    {
        return $this->bankaSiparisNo;
    }

    public function getBankaUzakSiparisNo(): ?string
    {
        return $this->bankaUzakSiparisNo;
    }

    public function getBankaIslemNo(): ?string
    {
        return $this->bankaIslemNo;
    }

    public function getBankaReferansNo(): ?string
    {
        return $this->bankaReferansNo;
    }

    public function getBankaOnayKodu(): ?string
    {
        return $this->bankaOnayKodu;
    }

    public function getBankaOdemeModeli(): ?string
    {
        return $this->bankaOdemeModeli;
    }

    public function getHataKodu(): ?string
    {
        return $this->hataKodu;
    }

    public function getHataMesaji(): ?string
    {
        return $this->hataMesaji;
    }

    public function getBasariliDonusUrl(): ?string
    {
        return $this->basariliDonusUrl;
    }

    public function setBasariliDonusUrl(?string $url): self
    {
        $this->basariliDonusUrl = $url !== null && trim($url) !== '' ? trim($url) : null;

        return $this;
    }

    public function getBasarisizDonusUrl(): ?string
    {
        return $this->basarisizDonusUrl;
    }

    public function setBasarisizDonusUrl(?string $url): self
    {
        $this->basarisizDonusUrl = $url !== null && trim($url) !== '' ? trim($url) : null;

        return $this;
    }

    public function getMusteriIp(): ?string
    {
        return $this->musteriIp;
    }

    public function setMusteriIp(?string $ip): self
    {
        $this->musteriIp = $ip !== null && trim($ip) !== '' ? trim($ip) : null;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getEkVeri(): array
    {
        return $this->ekVeri;
    }

    public function getSonGecerlilikTarihi(): \DateTimeImmutable
    {
        return $this->sonGecerlilikTarihi;
    }

    public function getTamamlanmaTarihi(): ?\DateTimeImmutable
    {
        return $this->tamamlanmaTarihi;
    }

    public function getOlusturulmaTarihi(): \DateTimeImmutable
    {
        return $this->olusturulmaTarihi;
    }

    public function getGuncellenmeTarihi(): \DateTimeImmutable
    {
        return $this->guncellenmeTarihi;
    }
}
