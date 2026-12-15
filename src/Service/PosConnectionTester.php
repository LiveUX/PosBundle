<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Enum\PosLogOperation;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosAccountMapper;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosConfigResolver;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Model\PosAccountConfig;

/**
 * Admin paneli ve CLI için kart çekimi yapmadan POS hesap yapılandırmasını ve
 * sürücü bütünlüğünü doğrulayan bağlantı testi servisi.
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
    public function test(PosAccountConfig $account, ?string $clientIp = null): array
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
            ];

            if ($account->provider !== PosProvider::MOCK) {
                $bankConfig = $this->configResolver->resolve($account);
                $this->accountMapper->map($account, $bankConfig['class']);
                $details['odemeUcNoktasi'] = $bankConfig['gateway_endpoints']['payment_api'];
                $details['ucDsUcNoktasi'] = $bankConfig['gateway_endpoints']['gateway_3d'] ?? null;
            }

            $message = sprintf(
                '"%s" (%s / %s) POS yapılandırması ve şifreli kimlik doğrulaması başarılı.',
                $account->name,
                $account->provider->label(),
                $account->environment->label(),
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
}
