<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Gateway;

use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Exception\PosConfigurationException;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosAccountMapper;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosConfigResolver;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosCredentials;
use Mews\Pos\Factory\PosFactory;
use Mews\Pos\PosInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class MewsPosAccountMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{PosProvider, PosCredentials}>
     */
    public static function provideTurkishBankProviders(): iterable
    {
        yield 'Garanti GVPS' => [
            PosProvider::GARANTI_GVPS,
            new PosCredentials(merchantId: '7000679', terminalId: '30691297', username: 'PROVAUT', password: '123', storeKey: '12345678'),
        ];
        yield 'İş Bankası EST' => [
            PosProvider::ISBANK_EST,
            new PosCredentials(merchantId: '700655000200', username: 'ISBANKAPI', password: 'ISBANK07', storeKey: 'TRPS0200'),
        ];
        yield 'Akbank Yeni POS' => [
            PosProvider::AKBANK_POS,
            new PosCredentials(merchantId: '100100000', terminalId: '10010000', storeKey: 'SECRETKEY'),
        ];
        yield 'Ziraat EST' => [
            PosProvider::ZIRAAT_EST,
            new PosCredentials(merchantId: '190100000', username: 'ZIRAATAPI', password: 'PASS', storeKey: 'STOREKEY'),
        ];
        yield 'Halkbank EST' => [
            PosProvider::HALKBANK_EST,
            new PosCredentials(merchantId: '500000000', username: 'HALKAPI', password: 'PASS', storeKey: 'STOREKEY'),
        ];
        yield 'TEB EST' => [
            PosProvider::TEB_EST,
            new PosCredentials(merchantId: '400000000', username: 'TEBAPI', password: 'PASS', storeKey: 'STOREKEY'),
        ];
        yield 'QNB PayFor' => [
            PosProvider::QNB_PAYFOR,
            new PosCredentials(merchantId: '085300000009704', username: 'QNB_API_KULLANICI', password: 'PASS', storeKey: 'STOREKEY'),
        ];
        yield 'Yapı Kredi PosNet' => [
            PosProvider::YAPIKREDI_POSNET,
            new PosCredentials(merchantId: '6706598320', terminalId: '67322946', username: '27426', storeKey: '10,10,10,10,10,10,10,10'),
        ];
        yield 'VakıfBank PayFlex V4' => [
            PosProvider::VAKIFBANK_VPOS,
            new PosCredentials(merchantId: '000000000111111', terminalId: 'VP000579', password: 'PASS'),
        ];
        yield 'Kuveyt Türk' => [
            PosProvider::KUVEYTTURK,
            new PosCredentials(merchantId: '496', terminalId: '400235', username: 'apiuser', storeKey: 'Api123'),
        ];
        yield 'DenizBank InterVPOS' => [
            PosProvider::DENIZBANK_INTERVPOS,
            new PosCredentials(merchantId: '3123', username: 'InterTestApi', password: '3', storeKey: 'gDg1N'),
        ];
        yield 'Opsiyonel PayTR' => [
            PosProvider::PAYTR,
            new PosCredentials(merchantId: '100001', password: 'SALT', storeKey: 'KEY'),
        ];
        yield 'Opsiyonel iyzico' => [
            PosProvider::IYZICO,
            new PosCredentials(merchantId: 'sandbox-api', storeKey: 'sandbox-secret'),
        ];
        yield 'Opsiyonel ParamPOS' => [
            PosProvider::PARAMPOS,
            new PosCredentials(merchantId: '10738', username: 'Test', password: 'Test', storeKey: '0c13d406-873b-403b-9c09-a5766840d98c'),
        ];
    }

    #[DataProvider('provideTurkishBankProviders')]
    public function testResolvesConfigAndCreatesMewsPosGateway(PosProvider $provider, PosCredentials $credentials): void
    {
        $resolver = new MewsPosConfigResolver();
        $mapper = new MewsPosAccountMapper();

        foreach ([PosEnvironment::TEST, PosEnvironment::LIVE] as $env) {
            $accountConfig = new PosAccountConfig(
                code: 'test-' . $provider->value,
                name: $provider->label(),
                provider: $provider,
                environment: $env,
                credentials: $credentials,
            );

            $bankConfig = $resolver->resolve($accountConfig);
            $mewsAccount = $mapper->map($accountConfig, $bankConfig['class']);
            $gateway = PosFactory::create($mewsAccount, $bankConfig, new EventDispatcher());

            self::assertInstanceOf(PosInterface::class, $gateway);
            self::assertSame($env->isTest(), $gateway->isTestMode());
        }
    }

    public function testMissingCredentialsThrowsTurkishConfigurationException(): void
    {
        $resolver = new MewsPosConfigResolver();
        $mapper = new MewsPosAccountMapper();

        $accountConfig = new PosAccountConfig(
            code: 'eksik-garanti',
            name: 'Garanti Eksik',
            provider: PosProvider::GARANTI_GVPS,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(merchantId: '7000679'),
        );

        $bankConfig = $resolver->resolve($accountConfig);

        $this->expectException(PosConfigurationException::class);
        $this->expectExceptionMessage('zorunlu kimlik bilgileri eksik');
        $mapper->map($accountConfig, $bankConfig['class']);
    }
}
