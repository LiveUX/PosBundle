<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Service;

use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Service\BinResolver;
use LiveUX\PosBundle\Service\DefaultTurkishBinCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class BinResolverTest extends TestCase
{
    public function testResolves8DigitCommercialBinOver6DigitIndividualBin(): void
    {
        $resolver = new BinResolver([new DefaultTurkishBinCatalog()], new ArrayAdapter());

        $individual = $resolver->resolve('4282209912345678');
        self::assertTrue($individual->matched);
        self::assertSame('428220', $individual->bin);
        self::assertSame('0062', $individual->bankCode);
        self::assertSame(CardFamily::BONUS, $individual->cardFamily);
        self::assertSame(CardType::CREDIT, $individual->cardType);
        self::assertFalse($individual->isCommercial);

        $commercial = $resolver->resolve('4282201012345678');
        self::assertTrue($commercial->matched);
        self::assertSame('42822010', $commercial->bin);
        self::assertSame(CardFamily::BONUS, $commercial->cardFamily);
        self::assertTrue($commercial->isCommercial);
    }

    public function testResolvesDebitAndUnknownTroyBins(): void
    {
        $resolver = new BinResolver([new DefaultTurkishBinCatalog()]);

        $debit = $resolver->resolve('48945500');
        self::assertTrue($debit->matched);
        self::assertSame(CardType::DEBIT, $debit->cardType);

        $unknownTroy = $resolver->resolve('97929999');
        self::assertFalse($unknownTroy->matched);
        self::assertSame(CardBrand::TROY, $unknownTroy->cardBrand);
        self::assertSame(CardFamily::OTHER, $unknownTroy->cardFamily);
    }

    public function testThrowsWhenBinShorterThan6Digits(): void
    {
        $resolver = new BinResolver([new DefaultTurkishBinCatalog()]);

        $this->expectException(\InvalidArgumentException::class);
        $resolver->resolve('42822');
    }
}
