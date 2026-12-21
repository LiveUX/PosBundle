<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller\Admin;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Exception\PosExceptionInterface;
use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use LiveUX\PosBundle\Repository\PosIslemLogRepository;
use LiveUX\PosBundle\Service\PosTransactionManager;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Opsiyonel Admin Paneli: Ödeme denemeleri, değişmez PosIslemLog kayıtları ve
 * tek tıkla İptal (Void) / Tam İade / Kısmi İade işlemleri.
 */
final readonly class PosIslemAdminController
{
    public function __construct(
        private OdemeDenemeRepository $denemeRepository,
        private PosIslemLogRepository $logRepository,
        private PosTransactionManager $transactionManager,
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
        private ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private ?AuthorizationCheckerInterface $authorizationChecker = null,
        private string $adminRole = 'ROLE_ADMIN',
    ) {
    }

    public function liste(): Response
    {
        $this->yetkiKontrol();

        return new Response($this->twig->render('@LiveUXPos/admin/islemler.html.twig', [
            'denemeler' => $this->denemeRepository->findRecent(50),
            'loglar' => $this->logRepository->findRecent(100),
        ]));
    }

    public function iadeEt(Request $request, string $id): Response
    {
        $this->yetkiKontrol();

        if ($this->csrfTokenManager !== null) {
            $token = (string) $request->request->get('_token', '');
            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('liveux_pos_iade_' . $id, $token))) {
                throw new AccessDeniedHttpException('Güvenlik belirteci (CSRF) geçersiz.');
            }
        }

        $deneme = $this->denemeRepository->findById($id);
        if (!$deneme instanceof OdemeDeneme) {
            throw new NotFoundHttpException('Ödeme denemesi bulunamadı.');
        }

        $mod = (string) $request->request->get('mod', 'auto');
        $rawKurus = $request->request->get('tutar_kurus');
        $tutarKurus = null;
        if ($rawKurus !== null && trim((string) $rawKurus) !== '') {
            $temizKurus = trim((string) $rawKurus);
            if (!ctype_digit($temizKurus) || (int) $temizKurus <= 0) {
                $this->flash($request, 'error', 'Geçersiz kısmi iade tutarı: yalnızca pozitif tam sayı kuruş değeri (ör. 15000 = 150,00 TL) giriniz.');

                return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_islemler'));
            }
            $tutarKurus = (int) $temizKurus;
        }
        $neden = trim((string) $request->request->get('neden', '')) ?: null;
        $ip = $request->getClientIp() ?? '127.0.0.1';

        try {
            $sonuc = match ($mod) {
                'void' => $this->transactionManager->void($deneme, $neden, $ip),
                'refund' => $this->transactionManager->refund($deneme, $tutarKurus, $neden, $ip),
                default => $this->transactionManager->cancelOrRefund($deneme, $tutarKurus, $neden, $ip),
            };

            $this->flash($request, $sonuc->success ? 'success' : 'error', $sonuc->gatewayResult->message ?? 'İşlem tamamlandı.');
        } catch (PosExceptionInterface $e) {
            $this->flash($request, 'error', $e->getMessage());
        }

        return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_islemler'));
    }

    private function yetkiKontrol(): void
    {
        if ($this->authorizationChecker !== null && !$this->authorizationChecker->isGranted($this->adminRole)) {
            throw new AccessDeniedHttpException('POS işlemlerini yönetme yetkiniz yok.');
        }
    }

    private function flash(Request $request, string $type, string $message): void
    {
        if ($request->hasSession()) {
            $session = $request->getSession();
            if ($session instanceof Session) {
                $session->getFlashBag()->add($type, $message);
            }
        }
    }
}
