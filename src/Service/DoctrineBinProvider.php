<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\BinProviderInterface;
use LiveUX\PosBundle\Model\BinInfo;
use LiveUX\PosBundle\Repository\BinKayitRepository;

/**
 * Yerel Doctrine BIN tablosu (liveux_pos_bin) üzerinden 8 hane -> 6 hane öncelikli çözümleyici.
 */
final readonly class DoctrineBinProvider implements BinProviderInterface
{
    public function __construct(
        private BinKayitRepository $repository,
    ) {
    }

    public function lookup(string $bin): ?BinInfo
    {
        $entity = $this->repository->findBestMatch($bin);
        if ($entity === null) {
            return null;
        }

        return new BinInfo(
            bin: $entity->getBin(),
            bankCode: $entity->getBankaKodu(),
            bankName: $entity->getBankaAdi(),
            cardFamily: $entity->getKartAilesi(),
            cardType: $entity->getKartTipi(),
            cardBrand: $entity->getKartMarkasi(),
            isCommercial: $entity->isTicariKart(),
            countryCode: $entity->getUlkeKodu(),
            source: $entity->getKaynak(),
            matched: true,
        );
    }
}
