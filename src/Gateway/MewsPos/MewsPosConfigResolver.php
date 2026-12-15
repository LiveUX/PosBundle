<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\MewsPos;

use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Exception\PosConfigurationException;
use LiveUX\PosBundle\Model\PosAccountConfig;
use Mews\Pos\PosInterface;

/**
 * mews/pos 2.0 için canlı ve test banka uç nokta yapılandırmalarını çözer.
 */
final class MewsPosConfigResolver
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $productionBanks = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $testBanks = null;

    /**
     * @return array{
     *     class: class-string<PosInterface>,
     *     gateway_configs: array{
     *         lang: PosInterface::LANG_TR,
     *         test_mode: bool,
     *         disable_3d_hash_check?: bool
     *     },
     *     gateway_endpoints: array{payment_api: non-empty-string, gateway_3d?: non-empty-string, gateway_3d_host?: non-empty-string, query_api?: non-empty-string}
     * }
     */
    public function resolve(PosAccountConfig $account): array
    {
        $bankKey = $account->provider->mewsConfigKey($account->environment);
        if ($bankKey === null) {
            throw new PosConfigurationException(sprintf('"%s" sağlayıcısı mews/pos çekirdeği ile eşleştirilemiyor.', $account->provider->value));
        }

        $banks = $account->environment === PosEnvironment::TEST
            ? $this->loadTestBanks()
            : $this->loadProductionBanks();

        $rawConfig = $banks[$bankKey] ?? null;
        if (!is_array($rawConfig)) {
            throw new PosConfigurationException(sprintf('"%s" (%s ortamı) için mews/pos banka yapılandırması bulunamadı.', $bankKey, $account->environment->value));
        }

        $gatewayClass = $rawConfig['class'] ?? null;
        if (!is_string($gatewayClass) || !is_a($gatewayClass, PosInterface::class, true)) {
            throw new PosConfigurationException(sprintf('"%s" için geçersiz mews/pos geçit sınıfı.', $bankKey));
        }

        /** @var array<string, mixed> $rawEndpoints */
        $rawEndpoints = is_array($rawConfig['gateway_endpoints'] ?? null) ? $rawConfig['gateway_endpoints'] : [];
        foreach ($account->endpointOverrides as $key => $url) {
            $trimmedUrl = trim($url);
            if ($trimmedUrl !== '') {
                $rawEndpoints[$key] = $trimmedUrl;
            }
        }

        $paymentApi = $rawEndpoints['payment_api'] ?? null;
        if (!is_string($paymentApi) || $paymentApi === '') {
            throw new PosConfigurationException(sprintf('"%s" için payment_api uç noktası tanımlı değil.', $bankKey));
        }

        $endpoints = ['payment_api' => $paymentApi];
        foreach (['gateway_3d', 'gateway_3d_host', 'query_api'] as $optKey) {
            if (is_string($rawEndpoints[$optKey] ?? null) && $rawEndpoints[$optKey] !== '') {
                $endpoints[$optKey] = $rawEndpoints[$optKey];
            }
        }

        /** @var array<string, mixed> $existingGatewayConfigs */
        $existingGatewayConfigs = is_array($rawConfig['gateway_configs'] ?? null) ? $rawConfig['gateway_configs'] : [];

        $gatewayConfigs = [
            'lang' => PosInterface::LANG_TR,
            'test_mode' => $account->environment->isTest(),
        ];

        $disableHash = $account->disable3dHashCheck || (($existingGatewayConfigs['disable_3d_hash_check'] ?? false) === true);
        if ($disableHash) {
            $gatewayConfigs['disable_3d_hash_check'] = true;
        }

        return [
            'class' => $gatewayClass,
            'gateway_configs' => $gatewayConfigs,
            'gateway_endpoints' => $endpoints,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadProductionBanks(): array
    {
        if ($this->productionBanks === null) {
            $this->productionBanks = $this->loadBanksFile('pos_production.php');
        }

        return $this->productionBanks;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadTestBanks(): array
    {
        if ($this->testBanks === null) {
            $this->testBanks = $this->loadBanksFile('pos_test.php');
        }

        return $this->testBanks;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadBanksFile(string $fileName): array
    {
        $mewsPosReflection = new \ReflectionClass(PosInterface::class);
        $sourceFile = $mewsPosReflection->getFileName();
        if ($sourceFile === false) {
            throw new PosConfigurationException('mews/pos paket dizini çözümlenemedi.');
        }

        $configFile = dirname($sourceFile, 2) . '/config/' . $fileName;
        if (!is_file($configFile)) {
            throw new PosConfigurationException(sprintf('mews/pos yapılandırma dosyası bulunamadı: %s', $fileName));
        }

        $loaded = require $configFile;
        if (!is_array($loaded) || !is_array($loaded['banks'] ?? null)) {
            throw new PosConfigurationException(sprintf('mews/pos yapılandırma dosyası geçersiz: %s', $fileName));
        }

        /** @var array<string, array<string, mixed>> $banks */
        $banks = $loaded['banks'];

        return $banks;
    }
}
