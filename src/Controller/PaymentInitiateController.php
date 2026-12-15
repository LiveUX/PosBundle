<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller;

use LiveUX\PosBundle\Contract\OrderContextProviderInterface;
use LiveUX\PosBundle\Exception\PosExceptionInterface;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Ödeme başlatma JSON uç noktası.
 * Kart numarası/CVV verisini yalnızca bellek içinde işler; asla DB veya loglara yazmaz.
 */
final readonly class PaymentInitiateController
{
    public const string CSRF_TOKEN_ID = 'liveux_pos_checkout';

    public function __construct(
        private PaymentOrchestrator $orchestrator,
        private UrlGeneratorInterface $urlGenerator,
        private ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private ?RateLimiterFactoryInterface $rateLimiter = null,
        private ?OrderContextProviderInterface $orderContextProvider = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if ($this->rateLimiter !== null) {
            $limit = $this->rateLimiter->create('pay_' . ($request->getClientIp() ?? 'unknown'))->consume(1);
            if (!$limit->isAccepted()) {
                return new JsonResponse([
                    'basarili' => false,
                    'mesaj' => 'Çok fazla ödeme denemesi algılandı. Lütfen bekleyip tekrar deneyin.',
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }
        }

        $payload = $this->extractPayload($request);

        if ($this->csrfTokenManager !== null) {
            $csrfValue = is_scalar($payload['_token'] ?? null) ? (string) $payload['_token'] : (string) $request->headers->get('X-CSRF-Token', '');
            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $csrfValue))) {
                return new JsonResponse([
                    'basarili' => false,
                    'mesaj' => 'Güvenlik belirteci (CSRF) doğrulanamadı. Sayfayı yenileyip tekrar deneyin.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        if ($this->orderContextProvider === null) {
            return new JsonResponse([
                'basarili' => false,
                'mesaj' => 'OrderContextProviderInterface servisi yapılandırılmamış. Sipariş tutarı sunucu tarafında doğrulanamıyor.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $orderRef = is_scalar($payload['siparis_referansi'] ?? null) ? trim((string) $payload['siparis_referansi']) : '';
        if ($orderRef === '') {
            return new JsonResponse([
                'basarili' => false,
                'mesaj' => 'Sipariş referansı zorunludur.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $orderContext = $this->orderContextProvider->resolveOrderContext($orderRef);
        if ($orderContext === null) {
            return new JsonResponse([
                'basarili' => false,
                'mesaj' => 'Sipariş bulunamadı veya ödemeye uygun durumda değil.',
            ], Response::HTTP_NOT_FOUND);
        }

        $installment = is_numeric($payload['taksit'] ?? null) ? max(1, (int) $payload['taksit']) : 1;
        $viewportWidth = is_numeric($payload['ekran_genisligi'] ?? null) ? (int) $payload['ekran_genisligi'] : null;
        $preferredPos = is_scalar($payload['pos_kodu'] ?? null) && trim((string) $payload['pos_kodu']) !== ''
            ? trim((string) $payload['pos_kodu'])
            : null;

        try {
            $card = new CardInput(
                number: is_scalar($payload['kart_no'] ?? null) ? (string) $payload['kart_no'] : '',
                expireMonth: is_scalar($payload['son_kullanma_ay'] ?? null) ? (string) $payload['son_kullanma_ay'] : '',
                expireYear: is_scalar($payload['son_kullanma_yil'] ?? null) ? (string) $payload['son_kullanma_yil'] : '',
                cvv: is_scalar($payload['cvv'] ?? null) ? (string) $payload['cvv'] : '',
                holderName: is_scalar($payload['kart_sahibi'] ?? null) ? (string) $payload['kart_sahibi'] : '',
            );

            $formData = $this->orchestrator->initiate3DPayment(
                orderContext: $orderContext,
                card: $card,
                requestedInstallment: $installment,
                callbackUrlBuilder: fn (string $token, string $imza): string => $this->urlGenerator->generate(
                    'liveux_pos_3ds_callback',
                    ['token' => $token, 'imza' => $imza],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
                viewportWidthPx: $viewportWidth,
                preferredPosCode: $preferredPos,
                clientIp: $request->getClientIp(),
            );

            return new JsonResponse([
                'basarili' => true,
                'ucDs' => $formData->toArray(),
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
