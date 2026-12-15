<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\BinProviderInterface;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Model\BinInfo;
use LiveUX\PosBundle\Profiler\PosProfilerRecorder;
use LiveUX\PosBundle\Security\CardMasker;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Kartın ilk 6 veya 8 hanesinden banka, kart ailesi, kart tipi (CREDIT/DEBIT) ve
 * ticari kart bilgisini önbellek destekli zincir sağlayıcılarla çözer.
 */
final readonly class BinResolver
{
    /** @var list<BinProviderInterface> */
    private array $providers;

    /**
     * @param iterable<BinProviderInterface> $providers
     */
    public function __construct(
        iterable $providers,
        private ?CacheItemPoolInterface $cachePool = null,
        private int $cacheTtl = 3600,
        private ?PosProfilerRecorder $profilerRecorder = null,
    ) {
        $list = [];
        foreach ($providers as $provider) {
            $list[] = $provider;
        }
        $this->providers = $list;
    }

    public function resolve(string $rawBinOrCardPrefix): BinInfo
    {
        $digits = CardMasker::onlyDigits($rawBinOrCardPrefix);
        if (strlen($digits) < 6) {
            throw new \InvalidArgumentException('BIN sorgulaması için kartın en az ilk 6 hanesi gereklidir.');
        }

        $prefix = substr($digits, 0, min(8, strlen($digits)));
        $startedAt = hrtime(true);

        $cacheKey = 'liveux_pos_bin_' . $prefix;
        if ($this->cachePool !== null) {
            $item = $this->cachePool->getItem($cacheKey);
            if ($item->isHit() && $item->get() instanceof BinInfo) {
                $cached = $item->get();
                $this->recordTelemetry($cached, $startedAt, true);

                return $cached;
            }
        }

        $resolved = null;
        foreach ($this->providers as $provider) {
            $candidate = $provider->lookup($prefix);
            if ($candidate instanceof BinInfo) {
                $resolved = $candidate;
                break;
            }
        }

        if ($resolved === null) {
            $resolved = new BinInfo(
                bin: substr($prefix, 0, 6),
                bankCode: null,
                bankName: null,
                cardFamily: CardFamily::OTHER,
                cardType: CardType::UNKNOWN,
                cardBrand: CardBrand::detectFromBin($prefix),
                isCommercial: false,
                countryCode: 'TR',
                source: 'eslesmedi',
                matched: false,
            );
        }

        if ($this->cachePool !== null) {
            $item = $this->cachePool->getItem($cacheKey);
            $item->set($resolved);
            $item->expiresAfter(max(60, $this->cacheTtl));
            $this->cachePool->save($item);
        }

        $this->recordTelemetry($resolved, $startedAt, false);

        return $resolved;
    }

    private function recordTelemetry(BinInfo $info, int $startedAtNs, bool $fromCache): void
    {
        if ($this->profilerRecorder === null) {
            return;
        }

        $durationMs = (int) round((hrtime(true) - $startedAtNs) / 1_000_000);
        $this->profilerRecorder->record(
            'bin_sorgu',
            sprintf('BIN %s -> %s / %s', $info->bin, $info->bankName ?? 'Bilinmiyor', $info->cardFamily->label()),
            $info->matched,
            $durationMs,
            [
                'bin' => $info->bin,
                'aile' => $info->cardFamily->value,
                'tip' => $info->cardType->value,
                'ticari' => $info->isCommercial,
                'kaynak' => $fromCache ? 'onbellek' : $info->source,
            ],
        );
    }
}
