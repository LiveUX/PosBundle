<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller;

use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PayTR sunucudan-sunucuya asenkron ödeme bildirim (Bildirim URL) denetleyicisi.
 * PayTR panelinde Bildirim URL olarak `/_pos/webhook/paytr` tanımlanır; doğrulama sonrası düz metin `OK` döner.
 */
final readonly class PayTrWebhookController
{
    public function __construct(
        private PaymentOrchestrator $orchestrator,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->request->all();
        if ($payload === []) {
            return new Response('BAD_REQUEST', Response::HTTP_BAD_REQUEST, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        try {
            $this->orchestrator->handlePayTrWebhook($payload, $request->getClientIp() ?? '127.0.0.1');
        } catch (PosSecurityException) {
            return new Response('FORBIDDEN', Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return new Response('OK', Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
