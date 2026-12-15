<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;

/**
 * Bir POS hesabının çözülmüş çalışma zamanı yapılandırması.
 */
final readonly class PosAccountConfig
{
    /**
     * @param array<string, string> $endpointOverrides İsteğe bağlı özel banka uç noktaları (payment_api, gateway_3d, query_api)
     */
    public function __construct(
        public string $code,
        public string $name,
        public PosProvider $provider,
        public PosEnvironment $environment,
        #[\SensitiveParameter]
        public PosCredentials $credentials,
        public ?CardFamily $cardFamily = null,
        public ?string $bankCode = null,
        public ThreeDsMode $threeDsMode = ThreeDsMode::AUTO,
        public bool $active = true,
        public bool $defaultFallback = false,
        public int $priority = 0,
        public bool $installmentsEnabled = true,
        public bool $passCommissionToCustomer = false,
        public int $minInstallmentAmountMinor = 10000,
        public bool $commercialInstallmentEnabled = true,
        public int $iframeMobileBreakpointPx = 640,
        public bool $disable3dHashCheck = false,
        public array $endpointOverrides = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'provider' => $this->provider->value,
            'environment' => $this->environment->value,
            'cardFamily' => $this->cardFamily?->value,
            'bankCode' => $this->bankCode,
            'threeDsMode' => $this->threeDsMode->value,
            'active' => $this->active,
            'defaultFallback' => $this->defaultFallback,
            'priority' => $this->priority,
            'installmentsEnabled' => $this->installmentsEnabled,
            'passCommissionToCustomer' => $this->passCommissionToCustomer,
            'minInstallmentAmountMinor' => $this->minInstallmentAmountMinor,
            'commercialInstallmentEnabled' => $this->commercialInstallmentEnabled,
            'credentials' => $this->credentials->__debugInfo(),
        ];
    }
}
