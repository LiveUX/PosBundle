<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosLogOperation;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Profiler\PosProfilerRecorder;
use LiveUX\PosBundle\Repository\PosIslemLogRepository;
use Psr\Clock\ClockInterface;

/**
 * Tüm 3DS başlatma, banka dönüş, provizyon, iptal (Void) ve iade hareketlerini
 * değişmez PosIslemLog tablosuna maskelenmiş olarak kaydeder.
 */
final readonly class PosAuditLogger
{
    public function __construct(
        private PosIslemLogRepository $logRepository,
        private ?ClockInterface $clock = null,
        private ?PosProfilerRecorder $profilerRecorder = null,
    ) {
    }

    /**
     * @param array<mixed, mixed> $istekVerisi
     * @param array<mixed, mixed> $yanitVerisi
     */
    public function log(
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
    ): PosIslemLog {
        $entry = new PosIslemLog(
            posHesapKodu: $posHesapKodu,
            saglayici: $saglayici,
            islemTuru: $islemTuru,
            basarili: $basarili,
            odemeDenemeId: $odemeDenemeId,
            siparisReferansi: $siparisReferansi,
            tutarKurus: $tutarKurus,
            paraBirimi: $paraBirimi,
            yanitKodu: $yanitKodu,
            yanitMesaji: $yanitMesaji,
            maskeliKartNo: $maskeliKartNo,
            istekVerisi: $istekVerisi,
            yanitVerisi: $yanitVerisi,
            istemciIp: $istemciIp,
            sureMs: $sureMs,
            olusturulmaTarihi: $this->clock?->now() ?? new \DateTimeImmutable(),
        );

        $this->logRepository->append($entry);

        $this->profilerRecorder?->record(
            $islemTuru->value,
            sprintf('[%s] %s (%s)', $posHesapKodu, $islemTuru->label(), $basarili ? 'Başarılı' : 'Başarısız'),
            $basarili,
            $sureMs,
            [
                'saglayici' => $saglayici->value,
                'denemeId' => $odemeDenemeId,
                'tutarKurus' => $tutarKurus,
                'yanitKodu' => $yanitKodu,
            ],
        );

        return $entry;
    }
}
