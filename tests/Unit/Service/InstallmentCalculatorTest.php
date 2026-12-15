<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Service;

use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Model\BinInfo;
use LiveUX\PosBundle\Model\InstallmentRuleConfig;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosCredentials;
use LiveUX\PosBundle\Service\InstallmentCalculator;
use PHPUnit\Framework\TestCase;

final class InstallmentCalculatorTest extends TestCase
{
    public function testCalculatesCommissionPassedToCustomerAndMerchantAbsorbed(): void
    {
        $calculator = new InstallmentCalculator();
        $accountPass = new PosAccountConfig(
            code: 'garanti',
            name: 'Garanti Bonus',
            provider: PosProvider::GARANTI_GVPS,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(),
            installmentsEnabled: true,
            passCommissionToCustomer: true,
            minInstallmentAmountMinor: 10000,
        );

        $creditBin = new BinInfo('428220', '0062', 'Garanti BBVA', CardFamily::BONUS, CardType::CREDIT, CardBrand::VISA, false);
        $rules = [
            new InstallmentRuleConfig(installmentCount: 3, commissionRate: '2.4500'),
            new InstallmentRuleConfig(installmentCount: 6, commissionRate: '6.0000', passCommissionToCustomerOverride: false),
        ];

        $plan = $calculator->calculate($accountPass, $creditBin, 10000, Currency::TRY, $rules);

        self::assertTrue($plan->installmentsAvailable);
        self::assertCount(3, $plan->options);

        // 3 Taksit: vade farkı müşteriye yansıtılır (10000 * 2.45% = 245 kuruş -> toplam 10245 kuruş)
        $opt3 = $plan->findOption(3);
        self::assertNotNull($opt3);
        self::assertSame(245, $opt3->commissionAmountMinor);
        self::assertSame(245, $opt3->customerFeeMinor);
        self::assertSame(0, $opt3->merchantFeeMinor);
        self::assertSame(10245, $opt3->totalAmountMinor);
        self::assertSame(3415, $opt3->monthlyAmountMinor);
        self::assertTrue($opt3->feePassedToCustomer);

        // 6 Taksit: kural düzeyinde firma karşılasın override edilmiş
        $opt6 = $plan->findOption(6);
        self::assertNotNull($opt6);
        self::assertSame(600, $opt6->commissionAmountMinor);
        self::assertSame(0, $opt6->customerFeeMinor);
        self::assertSame(600, $opt6->merchantFeeMinor);
        self::assertSame(10000, $opt6->totalAmountMinor);
        self::assertFalse($opt6->feePassedToCustomer);
    }

    public function testDebitCardAndBelowMinAmountBlockInstallments(): void
    {
        $calculator = new InstallmentCalculator();
        $account = new PosAccountConfig(
            code: 'isbank',
            name: 'İş Bankası',
            provider: PosProvider::ISBANK_EST,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(),
            installmentsEnabled: true,
            minInstallmentAmountMinor: 50000,
        );
        $rules = [new InstallmentRuleConfig(installmentCount: 3, commissionRate: '3.0000')];

        $debitBin = new BinInfo('415565', '0064', 'İş Bankası', CardFamily::MAXIMUM, CardType::DEBIT, CardBrand::VISA, false);
        $debitPlan = $calculator->calculate($account, $debitBin, 100000, Currency::TRY, $rules);
        self::assertFalse($debitPlan->installmentsAvailable);
        self::assertCount(1, $debitPlan->options);

        $creditBin = new BinInfo('454360', '0064', 'İş Bankası', CardFamily::MAXIMUM, CardType::CREDIT, CardBrand::VISA, false);
        $lowPlan = $calculator->calculate($account, $creditBin, 25000, Currency::TRY, $rules);
        self::assertFalse($lowPlan->installmentsAvailable);
        self::assertCount(1, $lowPlan->options);
    }

    public function testCommercialCardRulesOverrideIndividualRules(): void
    {
        $calculator = new InstallmentCalculator();
        $account = new PosAccountConfig(
            code: 'garanti',
            name: 'Garanti Bonus',
            provider: PosProvider::GARANTI_GVPS,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(),
            installmentsEnabled: true,
            passCommissionToCustomer: true,
            minInstallmentAmountMinor: 10000,
            commercialInstallmentEnabled: true,
        );

        $rules = [
            new InstallmentRuleConfig(installmentCount: 3, commissionRate: '3.0000', allowIndividual: true, allowCommercial: true, commercialOnly: false),
            new InstallmentRuleConfig(installmentCount: 3, commissionRate: '1.5000', allowIndividual: false, allowCommercial: true, commercialOnly: true),
            new InstallmentRuleConfig(installmentCount: 9, commissionRate: '9.0000', allowIndividual: false, allowCommercial: true, commercialOnly: true),
        ];

        $individualBin = new BinInfo('428220', '0062', 'Garanti BBVA', CardFamily::BONUS, CardType::CREDIT, CardBrand::VISA, false);
        $indPlan = $calculator->calculate($account, $individualBin, 100000, Currency::TRY, $rules);
        self::assertNull($indPlan->findOption(9));
        self::assertSame(3000, $indPlan->findOption(3)?->customerFeeMinor);

        $commercialBin = new BinInfo('42822010', '0062', 'Garanti BBVA', CardFamily::BONUS, CardType::CREDIT, CardBrand::VISA, true);
        $comPlan = $calculator->calculate($account, $commercialBin, 100000, Currency::TRY, $rules);
        self::assertNotNull($comPlan->findOption(9));
        $opt3Com = $comPlan->findOption(3);
        self::assertNotNull($opt3Com);
        self::assertSame(1500, $opt3Com->customerFeeMinor);
        self::assertTrue($opt3Com->commercialRuleApplied);
    }
}
