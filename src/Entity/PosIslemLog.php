<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosLogOperation;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Security\CardMasker;
use LiveUX\PosBundle\Security\SensitiveDataSanitizer;
use Symfony\Component\Uid\Uuid;

/**
 * Değişmez (append-only / readOnly) Sanal POS işlem denetim günlüğü.
 * Tüm 3DS başlatma, banka dönüş, provizyon, iptal (Void) ve iade hareketlerini maskelenmiş olarak saklar.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'liveux_pos_islem_log')]
#[ORM\Index(name: 'idx_liveux_pos_log_deneme', columns: ['odeme_deneme_id'])]
#[ORM\Index(name: 'idx_liveux_pos_log_siparis', columns: ['siparis_referansi'])]
#[ORM\Index(name: 'idx_liveux_pos_log_tarih', columns: ['olusturulma_tarihi'])]
class PosIslemLog
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 36)]
    private string $id;

    #[ORM\Column(name: 'odeme_deneme_id', type: Types::STRING, length: 36, nullable: true)]
    private ?string $odemeDenemeId;

    #[ORM\Column(name: 'siparis_referansi', type: Types::STRING, length: 128, nullable: true)]
    private ?string $siparisReferansi;

    #[ORM\Column(name: 'pos_hesap_kodu', type: Types::STRING, length: 64)]
    private string $posHesapKodu;

    #[ORM\Column(type: Types::STRING, length: 40, enumType: PosProvider::class)]
    private PosProvider $saglayici;

    #[ORM\Column(name: 'islem_turu', type: Types::STRING, length: 32, enumType: PosLogOperation::class)]
    private PosLogOperation $islemTuru;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $basarili;

    #[ORM\Column(name: 'tutar_kurus', type: Types::INTEGER, nullable: true)]
    private ?int $tutarKurus;

    #[ORM\Column(name: 'para_birimi', type: Types::STRING, length: 3, nullable: true, enumType: Currency::class)]
    private ?Currency $paraBirimi;

    #[ORM\Column(name: 'yanit_kodu', type: Types::STRING, length: 64, nullable: true)]
    private ?string $yanitKodu;

    #[ORM\Column(name: 'yanit_mesaji', type: Types::STRING, length: 500, nullable: true)]
    private ?string $yanitMesaji;

    #[ORM\Column(name: 'maskeli_kart_no', type: Types::STRING, length: 24, nullable: true)]
    private ?string $maskeliKartNo;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'istek_verisi', type: Types::JSON)]
    private array $istekVerisi;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'yanit_verisi', type: Types::JSON)]
    private array $yanitVerisi;

    #[ORM\Column(name: 'istemci_ip', type: Types::STRING, length: 45, nullable: true)]
    private ?string $istemciIp;

    #[ORM\Column(name: 'sure_ms', type: Types::INTEGER)]
    private int $sureMs;

    #[ORM\Column(name: 'olusturulma_tarihi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $olusturulmaTarihi;

    /**
     * @param array<mixed, mixed> $istekVerisi
     * @param array<mixed, mixed> $yanitVerisi
     */
    public function __construct(
        string $posHesapKodu,
        PosProvider $saglayici,
        PosLogOperation $islemTuru,
        bool $basarili,
        ?string $odemeDenemeId = null,
        ?string $siparisReferansi = null,
        ?int $tutarKurus = null,
        ?Currency $paraBirimi = null,
        ?string $yanitKodu = null,
        ?string $yanitMesaji = null,
        ?string $maskeliKartNo = null,
        array $istekVerisi = [],
        array $yanitVerisi = [],
        ?string $istemciIp = null,
        int $sureMs = 0,
        ?\DateTimeImmutable $olusturulmaTarihi = null,
    ) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->posHesapKodu = trim($posHesapKodu);
        $this->saglayici = $saglayici;
        $this->islemTuru = $islemTuru;
        $this->basarili = $basarili;
        $this->odemeDenemeId = $odemeDenemeId;
        $this->siparisReferansi = $siparisReferansi;
        $this->tutarKurus = $tutarKurus;
        $this->paraBirimi = $paraBirimi;
        $this->yanitKodu = $yanitKodu !== null ? substr($yanitKodu, 0, 64) : null;
        $this->yanitMesaji = $yanitMesaji !== null ? mb_substr(SensitiveDataSanitizer::sanitizeString($yanitMesaji), 0, 500) : null;
        $this->maskeliKartNo = $maskeliKartNo !== null
            ? (CardMasker::isAlreadyMasked($maskeliKartNo) ? $maskeliKartNo : CardMasker::mask($maskeliKartNo))
            : null;
        $this->istekVerisi = SensitiveDataSanitizer::sanitizeArray($istekVerisi);
        $this->yanitVerisi = SensitiveDataSanitizer::sanitizeArray($yanitVerisi);
        $this->istemciIp = $istemciIp;
        $this->sureMs = max(0, $sureMs);
        $this->olusturulmaTarihi = $olusturulmaTarihi ?? new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOdemeDenemeId(): ?string
    {
        return $this->odemeDenemeId;
    }

    public function getSiparisReferansi(): ?string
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

    public function getIslemTuru(): PosLogOperation
    {
        return $this->islemTuru;
    }

    public function isBasarili(): bool
    {
        return $this->basarili;
    }

    public function getTutarKurus(): ?int
    {
        return $this->tutarKurus;
    }

    public function getParaBirimi(): ?Currency
    {
        return $this->paraBirimi;
    }

    public function getYanitKodu(): ?string
    {
        return $this->yanitKodu;
    }

    public function getYanitMesaji(): ?string
    {
        return $this->yanitMesaji;
    }

    public function getMaskeliKartNo(): ?string
    {
        return $this->maskeliKartNo;
    }

    /**
     * @return array<string, mixed>
     */
    public function getIstekVerisi(): array
    {
        return $this->istekVerisi;
    }

    /**
     * @return array<string, mixed>
     */
    public function getYanitVerisi(): array
    {
        return $this->yanitVerisi;
    }

    public function getIstemciIp(): ?string
    {
        return $this->istemciIp;
    }

    public function getSureMs(): int
    {
        return $this->sureMs;
    }

    public function getOlusturulmaTarihi(): \DateTimeImmutable
    {
        return $this->olusturulmaTarihi;
    }
}
