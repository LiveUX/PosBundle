<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Entity\PosTaksitOran;
use LiveUX\PosBundle\Model\InstallmentRuleConfig;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Repository\PosHesapRepository;
use LiveUX\PosBundle\Repository\PosTaksitOranRepository;
use LiveUX\PosBundle\Security\PosCredentialManager;

/**
 * Admin panelinden yönetilen PosHesap ve PosTaksitOran kayıtlarını çözer.
 * Veritabanında kayıt bulunmayan hesap kodları için opsiyonel statik yapılandırmaya düşebilir.
 */
final readonly class DoctrinePosAccountProvider implements PosAccountProviderInterface
{
    /**
     * @param list<PosAccountConfig>                     $fallbackAccounts
     * @param array<string, list<InstallmentRuleConfig>> $fallbackRules
     */
    public function __construct(
        private PosHesapRepository $hesapRepository,
        private PosTaksitOranRepository $taksitRepository,
        private PosCredentialManager $credentialManager,
        private array $fallbackAccounts = [],
        private array $fallbackRules = [],
    ) {
    }

    public function getActiveAccounts(): array
    {
        $entities = $this->hesapRepository->findActiveOrdered();
        if ($entities !== []) {
            return array_map(fn (PosHesap $h): PosAccountConfig => $this->mapEntity($h), $entities);
        }

        return array_values(array_filter(
            $this->fallbackAccounts,
            static fn (PosAccountConfig $a): bool => $a->active,
        ));
    }

    public function getAccountByCode(string $code): ?PosAccountConfig
    {
        $normalized = strtolower(trim($code));
        if ($normalized === '') {
            return null;
        }

        $entity = $this->hesapRepository->findByKod($normalized);
        if ($entity instanceof PosHesap) {
            return $this->mapEntity($entity);
        }

        foreach ($this->fallbackAccounts as $fallback) {
            if (strtolower($fallback->code) === $normalized) {
                return $fallback;
            }
        }

        return null;
    }

    public function getInstallmentRules(string $posAccountCode): array
    {
        $normalized = strtolower(trim($posAccountCode));
        $entities = $this->taksitRepository->findActiveByPosHesapKod($normalized);
        if ($entities !== []) {
            return array_map(
                static fn (PosTaksitOran $r): InstallmentRuleConfig => new InstallmentRuleConfig(
                    installmentCount: $r->getTaksitSayisi(),
                    commissionRate: $r->getKomisyonOrani(),
                    minAmountMinor: $r->getMinTutarKurus(),
                    maxAmountMinor: $r->getMaxTutarKurus(),
                    allowIndividual: $r->isBireyselGecerli(),
                    allowCommercial: $r->isTicariGecerli(),
                    commercialOnly: $r->isSadeceTicari(),
                    passCommissionToCustomerOverride: $r->getVadeFarkiMusteriyeYansitOverride(),
                    active: $r->isAktif(),
                ),
                $entities,
            );
        }

        return $this->fallbackRules[$normalized] ?? [];
    }

    private function mapEntity(PosHesap $hesap): PosAccountConfig
    {
        return new PosAccountConfig(
            code: $hesap->getKod(),
            name: $hesap->getAd(),
            provider: $hesap->getSaglayici(),
            environment: $hesap->getOrtam(),
            credentials: $this->credentialManager->decryptForAccount($hesap),
            cardFamily: $hesap->getKartAilesi(),
            bankCode: $hesap->getBankaKodu(),
            threeDsMode: $hesap->getUcDsModu(),
            active: $hesap->isAktif(),
            defaultFallback: $hesap->isVarsayilanYedek(),
            priority: $hesap->getOncelik(),
            installmentsEnabled: $hesap->isTaksitAktif(),
            passCommissionToCustomer: $hesap->isVadeFarkiMusteriyeYansit(),
            minInstallmentAmountMinor: $hesap->getMinTaksitTutariKurus(),
            commercialInstallmentEnabled: $hesap->isTicariKartTaksitAktif(),
            iframeMobileBreakpointPx: $hesap->getMobilKirilimPx(),
            disable3dHashCheck: $hesap->isUcDsHashKontrolDevreDisi(),
            endpointOverrides: $hesap->getOzelUcNoktalar(),
        );
    }
}
