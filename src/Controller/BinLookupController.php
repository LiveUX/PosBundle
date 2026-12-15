<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Exception\PosExceptionInterface;
use LiveUX\PosBundle\Service\BinResolver;
use LiveUX\PosBundle\Service\InstallmentCalculator;
use LiveUX\PosBundle\Service\SmartPosRouter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * İlk 6-8 haneden kartın bankasını, kart ailesini, kart tipini, ticari kart durumunu,
 * yönlendirilecek POS hesabını ve taksit seçeneklerini döndüren JSON uç noktası.
 */
final readonly class BinLookupController
{
    public function __construct(
        private BinResolver $binResolver,
        private SmartPosRouter $router,
        private InstallmentCalculator $installmentCalculator,
        private PosAccountProviderInterface $accountProvider,
        private ?RateLimiterFactoryInterface $rateLimiter = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if ($this->rateLimiter !== null) {
            $limit = $this->rateLimiter->create('bin_' . ($request->getClientIp() ?? 'unknown'))->consume(1);
            if (!$limit->isAccepted()) {
                return new JsonResponse([
                    'basarili' => false,
                    'mesaj' => 'Çok fazla BIN sorgusu gönderildi. Lütfen kısa süre sonra tekrar deneyin.',
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }
        }

        $payload = $this->extractPayload($request);
        $rawBin = is_scalar($payload['bin'] ?? null) ? (string) $payload['bin'] : '';
        $amountMinor = is_numeric($payload['tutar_kurus'] ?? null) ? (int) $payload['tutar_kurus'] : 0;
        $currencyRaw = is_scalar($payload['para_birimi'] ?? null) ? strtoupper(trim((string) $payload['para_birimi'])) : Currency::TRY->value;
        $preferredPos = is_scalar($payload['pos_kodu'] ?? null) ? trim((string) $payload['pos_kodu']) : null;

        $currency = Currency::tryFrom($currencyRaw) ?? Currency::TRY;

        try {
            $binInfo = $this->binResolver->resolve($rawBin);
            $routing = $this->router->route($binInfo, $preferredPos !== '' ? $preferredPos : null);
            $plan = null;

            if ($amountMinor > 0) {
                $rules = $this->accountProvider->getInstallmentRules($routing->account->code);
                $plan = $this->installmentCalculator->calculate(
                    $routing->account,
                    $binInfo,
                    $amountMinor,
                    $currency,
                    $rules,
                );
            }

            return new JsonResponse([
                'basarili' => true,
                'bin' => $binInfo->toArray(),
                'yonlendirme' => [
                    'posKodu' => $routing->account->code,
                    'posAdi' => $routing->account->name,
                    'saglayici' => $routing->account->provider->value,
                    'saglayiciEtiket' => $routing->account->provider->label(),
                    'dogrudanBanka' => $routing->account->provider->isDirectBank(),
                    'yedekKullanildi' => $routing->usedFallback,
                    'neden' => $routing->reason,
                    'ucDsModu' => $routing->account->threeDsMode->value,
                ],
                'taksitPlani' => $plan?->toArray(),
            ]);
        } catch (\InvalidArgumentException|PosExceptionInterface $e) {
            return new JsonResponse([
                'basarili' => false,
                'mesaj' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPayload(Request $request): array
    {
        if ($request->isMethod('GET')) {
            return self::stringKeyArray($request->query->all());
        }

        $contentType = (string) $request->headers->get('Content-Type', '');
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode($request->getContent(), true);

            return is_array($decoded) ? self::stringKeyArray($decoded) : [];
        }

        return self::stringKeyArray($request->request->all());
    }

    /**
     * @param array<mixed, mixed> $raw
     *
     * @return array<string, mixed>
     */
    private static function stringKeyArray(array $raw): array
    {
        $out = [];
        foreach ($raw as $key => $value) {
            if (is_string($key)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
