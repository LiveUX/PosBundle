<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Gateway;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Exception\PosGatewayException;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosAccountMapper;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosConfigResolver;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosResponseNormalizer;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosCredentials;
use Nyholm\Psr7\Response as Psr7Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class MewsPosGatewayAdapterTest extends TestCase
{
    public function testKuveytTurkPrepare3DPaymentSendsTdv200XmlAndReturnsHtmlForm(): void
    {
        $capturedRequests = [];
        $fakePsr18 = new class($capturedRequests) implements ClientInterface {
            /** @param list<string> $capturedRequests */
            public function __construct(private array &$capturedRequests)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->capturedRequests[] = (string) $request->getBody();

                return new Psr7Response(
                    200,
                    ['Content-Type' => 'text/html; charset=UTF-8'],
                    '<!DOCTYPE html><html><body><form name="downloadForm" action="https://goguvenliodeme.bkm.com.tr/troy/approve" method="POST"><input type="hidden" name="goreq" value="abc"></form></body></html>',
                );
            }
        };

        $adapter = new MewsPosGatewayAdapter(
            new MewsPosConfigResolver(),
            new MewsPosAccountMapper(),
            new MewsPosResponseNormalizer(),
            new EventDispatcher(),
            null,
            $fakePsr18,
        );

        $account = new PosAccountConfig(
            code: 'kuveyt-test',
            name: 'Kuveyt Türk Test',
            provider: PosProvider::KUVEYTTURK,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(
                merchantId: '496',
                terminalId: '400235',
                username: 'apiuser',
                storeKey: 'Api123',
            ),
        );

        $attempt = new OdemeDeneme(
            siparisReferansi: 'SIP-KT-1',
            posHesapKodu: 'kuveyt-test',
            saglayici: PosProvider::KUVEYTTURK,
            paraBirimi: Currency::TRY,
            bazTutarKurus: 15000,
            toplamTutarKurus: 15000,
            bankaSiparisNo: 'SIPKT1-ABCD',
            callbackImza: str_repeat('a', 64),
            sonGecerlilikTarihi: new \DateTimeImmutable('+10 minutes'),
        );

        $order = new OrderContext(
            orderReference: 'SIP-KT-1',
            amountMinor: 15000,
            currency: Currency::TRY,
            customerEmail: 'musteri@ornek.com.tr',
            customerName: 'Test Müşteri',
            customerPhone: '+90 532 123 45 67',
            customerIp: '88.255.1.1',
            customerAddress: 'Merkez Mah. No:1',
            customerCity: 'Kocaeli',
            customerState: '41',
            customerZipCode: '41000',
        );

        $card = new CardInput('4282200000000007', '12', '2030', '123', 'TEST MUSTERI');
        $form = $adapter->prepare3DPayment($account, $attempt, $order, $card, 'https://ornek.local/_pos/callback/tok/sig');

        self::assertNotNull($form->rawHtml);
        self::assertStringContainsString('goguvenliodeme.bkm.com.tr', $form->rawHtml);
        self::assertCount(1, $capturedRequests);
        self::assertStringContainsString('<APIVersion>TDV2.0.0</APIVersion>', $capturedRequests[0]);
        self::assertStringContainsString('<DeviceChannel>02</DeviceChannel>', $capturedRequests[0]);
        self::assertStringContainsString('<BillAddrCity>Kocaeli</BillAddrCity>', $capturedRequests[0]);
        self::assertStringContainsString('<Subscriber>5321234567</Subscriber>', $capturedRequests[0]);
    }

    public function testKuveytTurkXmlErrorResponseThrowsPosGatewayException(): void
    {
        $fakePsr18 = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return new Psr7Response(
                    200,
                    ['Content-Type' => 'text/xml; charset=UTF-8'],
                    '<VPosTransactionResponseContract><ResponseCode>HashDataError</ResponseCode><ResponseMessage>Şifrelenen veriler uyuşmamaktadır.</ResponseMessage></VPosTransactionResponseContract>',
                );
            }
        };

        $adapter = new MewsPosGatewayAdapter(
            new MewsPosConfigResolver(),
            new MewsPosAccountMapper(),
            new MewsPosResponseNormalizer(),
            new EventDispatcher(),
            null,
            $fakePsr18,
        );

        $account = new PosAccountConfig(
            code: 'kuveyt-test',
            name: 'Kuveyt Türk Test',
            provider: PosProvider::KUVEYTTURK,
            environment: PosEnvironment::TEST,
            credentials: new PosCredentials(merchantId: '496', terminalId: '400235', username: 'apiuser', storeKey: 'Api123'),
        );

        $attempt = new OdemeDeneme(
            siparisReferansi: 'SIP-KT-ERR',
            posHesapKodu: 'kuveyt-test',
            saglayici: PosProvider::KUVEYTTURK,
            paraBirimi: Currency::TRY,
            bazTutarKurus: 1000,
            toplamTutarKurus: 1000,
            bankaSiparisNo: 'SIPKTERR-01',
            callbackImza: str_repeat('a', 64),
            sonGecerlilikTarihi: new \DateTimeImmutable('+10 minutes'),
        );

        $this->expectException(PosGatewayException::class);
        $this->expectExceptionMessage('Şifrelenen veriler uyuşmamaktadır.');
        $adapter->prepare3DPayment(
            $account,
            $attempt,
            new OrderContext('SIP-KT-ERR', 1000),
            new CardInput('4282200000000007', '12', '2030', '123', 'TEST'),
            'https://ornek.local/_pos/callback/tok/sig',
        );
    }
}
