<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller;

use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Session ve cookie'den tamamen bağımsız 3D Secure banka dönüş (callback) uç noktası.
 * Chrome SameSite=Lax oturum çerezi düşmelerinden etkilenmez; OdemeDeneme UUID + HMAC + Lock ile çalışır.
 */
final readonly class ThreeDsCallbackController
{
    public function __construct(
        private PaymentOrchestrator $orchestrator,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $token, string $imza): Response
    {
        $postData = $request->request->all();
        $queryData = $request->query->all();
        $rawPayload = $postData !== [] ? $postData : $queryData;
        $payload = [];
        foreach ($rawPayload as $key => $value) {
            $payload[(string) $key] = $value;
        }

        try {
            $result = $this->orchestrator->handle3DsCallback(
                attemptId: $token,
                signature: $imza,
                callbackPayload: $payload,
                clientIp: $request->getClientIp(),
            );
        } catch (PosSecurityException $e) {
            return new Response(
                $this->twig->render('@LiveUXPos/callback/iframe_bridge.html.twig', [
                    'basarili' => false,
                    'denemeId' => $token,
                    'siparisReferansi' => null,
                    'mesaj' => $e->getMessage(),
                    'yonlendirmeUrl' => null,
                    'targetOrigin' => $request->getSchemeAndHttpHost(),
                ]),
                Response::HTTP_FORBIDDEN,
                [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'X-Frame-Options' => 'SAMEORIGIN',
                ],
            );
        }

        $safeRedirectUrl = $this->sanitizeRedirectUrl($result->redirectUrl, $request);

        // Tam sayfa modundaysa ve dönüş URL'i tanımlıysa doğrudan 303 yönlendirme yap
        if ($result->attempt->getUcDsModu() === ThreeDsMode::FULL_PAGE && $safeRedirectUrl !== null) {
            return new RedirectResponse($safeRedirectUrl, Response::HTTP_SEE_OTHER);
        }

        // Modal (Iframe) modunda sıkı same-origin window.parent.postMessage köprüsünü bas
        $html = $this->twig->render('@LiveUXPos/callback/iframe_bridge.html.twig', [
            'basarili' => $result->success,
            'denemeId' => $result->attempt->getId(),
            'siparisReferansi' => $result->attempt->getSiparisReferansi(),
            'mesaj' => $result->message,
            'yonlendirmeUrl' => $safeRedirectUrl,
            'targetOrigin' => $request->getSchemeAndHttpHost(),
        ]);

        return new Response($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    /**
     * Açık yönlendirme (open redirect) saldırılarına karşı yalnızca aynı origin veya göreli yolları kabul eder.
     */
    private function sanitizeRedirectUrl(?string $url, Request $request): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $trimmed = trim($url);
        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $parsed = parse_url($trimmed);
        if (!is_array($parsed)) {
            return null;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if (($scheme === 'https' || $scheme === 'http') && $host === strtolower($request->getHost())) {
            return $trimmed;
        }

        return null;
    }
}
