<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Service;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Exception\PosRoutingException;
use LiveUX\PosBundle\Model\BinInfo;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosCredentials;
use LiveUX\PosBundle\Model\PosRoutingDecision;
use LiveUX\PosBundle\Service\SmartPosRouter;
use PHPUnit\Framework\TestCase;

final class SmartPosRouterTest extends TestCase
{
    public function testRoutesToMatchingCardFamilyPreferringDirectBankOverIntermediary(): void
    {
        $garanti = new PosAccountConfig(
            code: 'garanti-bonus',
            name: 'Garanti Bonus',
            provider: PosProvider::GARANTI_GVPS,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(),
            cardFamily: CardFamily::BONUS,
            bankCode: '0062',
            priority: 10,
        );

        $paytrFallback = new PosAccountConfig(
            code: 'paytr-yedek',
            name: 'PayTR Yedek',
            provider: PosProvider::PAYTR,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(),
            cardFamily: CardFamily::BONUS,
            defaultFallback: true,
            priority: 10,
        );

        $router = new SmartPosRouter($this->createProvider([$paytrFallback, $garanti]));

        $bonusBin = new BinInfo('428220', '0062', 'Garanti BBVA', CardFamily::BONUS, CardType::CREDIT, CardBrand::VISA, false);
        $decision = $router->route($bonusBin);

        self::assertSame('garanti-bonus', $decision->account->code);
        self::assertSame(PosRoutingDecision::REASON_CARD_FAMILY, $decision->reason);
        self::assertFalse($decision->usedFallback);

        // Eşleşmeyen kart ailesi varsayılan yedek POS'a düşmeli
        $parafBin = new BinInfo('498519', '0012', 'Halkbank', CardFamily::PARAF, CardType::CREDIT, CardBrand::VISA, false);
        $fallbackDecision = $router->route($parafBin);

        self::assertSame('paytr-yedek', $fallbackDecision->account->code);
        self::assertSame(PosRoutingDecision::REASON_DEFAULT_FALLBACK, $fallbackDecision->reason);
        self::assertTrue($fallbackDecision->usedFallback);
    }

    public function testThrowsWhenNoFallbackExistsForUnmatchedCard(): void
    {
        $garanti = new PosAccountConfig(
            code: 'garanti-bonus',
            name: 'Garanti Bonus',
            provider: PosProvider::GARANTI_GVPS,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(),
            cardFamily: CardFamily::BONUS,
            bankCode: '0062',
            defaultFallback: false,
        );

        $router = new SmartPosRouter($this->createProvider([$garanti]));
        $axessBin = new BinInfo('435508', '0046', 'Akbank', CardFamily::AXESS, CardType::CREDIT, CardBrand::VISA, false);

        $this->expectException(PosRoutingException::class);
        $router->route($axessBin);
    }

    /**
     * @param list<PosAccountConfig> $accounts
     */
    private function createProvider(array $accounts): PosAccountProviderInterface
    {
        return new class($accounts) implements PosAccountProviderInterface {
            /** @param list<PosAccountConfig> $accounts */
            public function __construct(private readonly array $accounts)
            {
            }

            public function getActiveAccounts(): array
            {
                return $this->accounts;
            }

            public function getAccountByCode(string $code): ?PosAccountConfig
            {
                foreach ($this->accounts as $a) {
                    if ($a->code === $code) {
                        return $a;
                    }
                }

                return null;
            }

            public function getInstallmentRules(string $posAccountCode): array
            {
                return [];
            }
        };
    }
}
