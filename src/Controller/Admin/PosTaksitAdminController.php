<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Controller\Admin;

use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Entity\PosTaksitOran;
use LiveUX\PosBundle\Form\PosTaksitOranType;
use LiveUX\PosBundle\Repository\PosHesapRepository;
use LiveUX\PosBundle\Repository\PosTaksitOranRepository;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Opsiyonel Admin Paneli: POS hesabı bazlı taksit oranları, vade farkı ve ticari kart kuralları yönetimi.
 */
final readonly class PosTaksitAdminController
{
    public function __construct(
        private PosHesapRepository $hesapRepository,
        private PosTaksitOranRepository $taksitRepository,
        private FormFactoryInterface $formFactory,
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
        private ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private ?AuthorizationCheckerInterface $authorizationChecker = null,
        private string $adminRole = 'ROLE_ADMIN',
    ) {
    }

    public function yonet(Request $request, int $id): Response
    {
        $this->yetkiKontrol();

        $hesap = $this->hesapRepository->findById($id);
        if (!$hesap instanceof PosHesap) {
            throw new NotFoundHttpException('POS hesabı bulunamadı.');
        }

        $yeniOran = new PosTaksitOran($hesap, 3, '0.0000');
        $form = $this->formFactory->create(PosTaksitOranType::class, $yeniOran);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->taksitRepository->save($yeniOran);

                return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_taksitler', ['id' => $id]));
            } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
                $form->get('taksitSayisi')->addError(new \Symfony\Component\Form\FormError('Bu POS hesabı için aynı taksit sayısı ve ticari kart kapsamında zaten bir kural mevcut.'));
            }
        }

        return new Response($this->twig->render('@LiveUXPos/admin/taksitler.html.twig', [
            'hesap' => $hesap,
            'oranlar' => $this->taksitRepository->findByPosHesap($hesap),
            'form' => $form->createView(),
        ]));
    }

    public function sil(Request $request, int $id): Response
    {
        $this->yetkiKontrol();

        if ($this->csrfTokenManager !== null) {
            $token = (string) $request->request->get('_token', '');
            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('liveux_pos_taksit_sil_' . $id, $token))) {
                throw new AccessDeniedHttpException('Güvenlik belirteci (CSRF) geçersiz.');
            }
        }

        $oran = $this->taksitRepository->findById($id);
        if (!$oran instanceof PosTaksitOran) {
            throw new NotFoundHttpException('Taksit kuralı bulunamadı.');
        }

        $hesapId = $oran->getPosHesap()->getId();
        $this->taksitRepository->remove($oran);

        return new RedirectResponse($this->urlGenerator->generate('liveux_pos_admin_taksitler', ['id' => $hesapId]));
    }

    private function yetkiKontrol(): void
    {
        if ($this->authorizationChecker !== null && !$this->authorizationChecker->isGranted($this->adminRole)) {
            throw new AccessDeniedHttpException('Taksit yönetimi için yetkiniz yok.');
        }
    }
}
