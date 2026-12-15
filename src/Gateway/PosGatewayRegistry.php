<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway;

use LiveUX\PosBundle\Contract\PosGatewayAdapterInterface;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Exception\PosConfigurationException;

/**
 * Kayıtlı tüm banka ve opsiyonel aracı POS adaptörlerini öncelik sırasına göre yönetir.
 */
final class PosGatewayRegistry
{
    /** @var list<PosGatewayAdapterInterface> */
    private array $adapters;

    /**
     * @param iterable<PosGatewayAdapterInterface> $adapters
     */
    public function __construct(iterable $adapters)
    {
        $this->adapters = [];
        foreach ($adapters as $adapter) {
            $this->adapters[] = $adapter;
        }
    }

    public function getAdapter(PosProvider $provider): PosGatewayAdapterInterface
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->supports($provider)) {
                return $adapter;
            }
        }

        throw new PosConfigurationException(sprintf('"%s" (%s) sağlayıcısı için etkin bir POS adaptörü bulunamadı. Aracı sürücü kullanıyorsanız "liveux_pos.intermediaries.enabled" ayarını etkinleştirin.', $provider->label(), $provider->value));
    }

    public function hasAdapter(PosProvider $provider): bool
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->supports($provider)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<PosGatewayAdapterInterface>
     */
    public function all(): array
    {
        return $this->adapters;
    }
}
