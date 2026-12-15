<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Contract;

use LiveUX\PosBundle\Model\InstallmentRuleConfig;
use LiveUX\PosBundle\Model\PosAccountConfig;

/**
 * Aktif POS hesaplarını ve taksit kurallarını çalışma zamanında sağlayan sözleşme.
 * Varsayılan olarak Doctrine ORM (PosHesap/PosTaksitOran) tablosundan okur.
 */
interface PosAccountProviderInterface
{
    /**
     * @return list<PosAccountConfig>
     */
    public function getActiveAccounts(): array;

    public function getAccountByCode(string $code): ?PosAccountConfig;

    /**
     * @return list<InstallmentRuleConfig>
     */
    public function getInstallmentRules(string $posAccountCode): array;
}
