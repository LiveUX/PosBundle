<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosLogOperation;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosAccountMapper;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosConfigResolver;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Model\PosAccountConfig;

/**
 * Admin paneli ve CLI için kart çekimi yapmadan POS hesap yapılandırmasını,
 * sürücü bütünlüğünü ve isteğe bağlı olarak canlı banka kimlik doğrulamasını (salt okunur) test eder.
 */
final readonly class PosConnectionTester
{
    public function __construct(
        private PosGatewayRegistry $registry,
        private MewsPosConfigResolver $configResolver,
        private MewsPosAccountMapper $accountMapper,
        private PosAuditLogger $auditLogger,
    ) {
    }

    /**
     * @return array{basarili: bool, mesaj: string, detaylar: array<string, mixed>}
     */
    public function test(PosAccountConfig $account, ?string $clientIp = null, bool $liveCheck = false): array
    {
        $startedAt = hrtime(true);

        try {
            if (!$this->registry->hasAdapter($account->provider)) {
                throw new \RuntimeException(sprintf('"%s" sağlayıcısı için kayıtlı adaptör etkin değil.', $account->provider->label()));
            }

            $details = [
                'kod' => $account->code,
                'saglayici' => $account->provider->label(),
                'ortam' => $account->environment->label(),
                'dogrudanBanka' => $account->provider->isDirectBank(),
                'canliKontrol' => $liveCheck,
            ];

            if ($account->provider !== PosProvider::MOCK) {
                $bankConfig = $this->configResolver->resolve($account);
                $this->accountMapper->map($account, $bankConfig['class']);
                $details['odemeUcNoktasi'] = $bankConfig['gateway_endpoints']['payment_api'];
                $details['ucDsUcNoktasi'] = $bankConfig['gateway_endpoints']['gateway_3d'] ?? null;
                $details['sorguUcNoktasi'] = $bankConfig['gateway_endpoints']['query_api'] ?? null;
            }

            if ($liveCheck && $account->provider !== PosProvider::MOCK) {
                $liveResult = $this->runReadOnlyStatusProbe($account);
                $details['canliYanitKodu'] = $liveResult['code'];
                $details['canliYanitMesaji'] = $liveResult['message'];
                if (!$liveResult['authOk']) {
                    throw new \RuntimeException($liveResult['message']);
                }
            }

            $message = sprintf(
                '"%s" (%s / %s) POS yapılandırması ve %s başarılı.',
                $account->name,
                $account->provider->label(),
                $account->environment->label(),
                $liveCheck ? 'canlı banka kimlik doğrulaması' : 'şifreli kimlik doğrulaması',
            );

            $this->auditLogger->log(
                posHesapKodu: $account->code,
                saglayici: $account->provider,
                islemTuru: PosLogOperation::CONNECTION_TEST,
                basarili: true,
                yanitKodu: 'OK',
                yanitMesaji: $message,
                yanitVerisi: $details,
                istemciIp: $clientIp,
                sureMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
            );

            return ['basarili' => true, 'mesaj' => $message, 'detaylar' => $details];
        } catch (\Throwable $e) {
            $this->auditLogger->log(
                posHesapKodu: $account->code,
                saglayici: $account->provider,
                islemTuru: PosLogOperation::CONNECTION_TEST,
                basarili: false,
                yanitKodu: 'TEST_FAILED',
                yanitMesaji: $e->getMessage(),
                istemciIp: $clientIp,
                sureMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
            );

            return [
                'basarili' => false,
                'mesaj' => 'Bağlantı testi başarısız: ' . $e->getMessage(),
                'detaylar' => ['saglayici' => $account->provider->value],
            ];
        }
    }

    /**
     * Salt okunur durum sorgusu (status) ile banka API kimlik/imza doğrulamasını test eder.
     *
     * @return array{authOk: bool, code: ?string, message: string}
     */
    private function runReadOnlyStatusProbe(PosAccountConfig $account): array
    {
        $adapter = $this->registry->getAdapter($account->provider);
        $probeAttempt = new OdemeDeneme(
            siparisReferansi: 'LIVEUX-PROBE',
            posHesapKodu: $account->code,
            saglayici: $account->provider,
            paraBirimi: Currency::TRY,
            bazTutarKurus: 100,
            toplamTutarKurus: 100,
            bankaSiparisNo: 'LIVEUXPROBE' . date('His'),
            callbackImza: str_repeat('0', 64),
            sonGecerlilikTarihi: new \DateTimeImmutable('+5 minutes'),
        );

        $res = $adapter->queryStatus($account, $probeAttempt);
        $errCode = $res->errorCode;

        // Var olmayan sipariş için kimlik doğrulaması geçip "kayıt bulunamadı" dönmesi bağlantının sağlıklı olduğunu gösterir
        $rawAll = $res->rawResponse['all'] ?? null;
        if (
            is_array($rawAll)
            && is_array($rawAll['GetMerchantOrderDetailResponse'] ?? null)
            && is_array($rawAll['GetMerchantOrderDetailResponse']['GetMerchantOrderDetailResult'] ?? null)
            && ($rawAll['GetMerchantOrderDetailResponse']['GetMerchantOrderDetailResult']['Success'] ?? null) === 'true'
        ) {
            return ['authOk' => true, 'code' => 'AUTH_OK', 'message' => 'Banka SOAP kimlik ve HashData doğrulaması onaylandı.'];
        }

        if ($res->success) {
            return ['authOk' => true, 'code' => $res->responseCode, 'message' => $res->message ?? 'Banka sorgu yanıtı başarılı.'];
        }

        return [
            'authOk' => false,
            'code' => $errCode ?? $res->responseCode,
            'message' => $res->message ?? 'Banka kimlik doğrulaması başarısız.',
        ];
    }
}
